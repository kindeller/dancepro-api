<?php

namespace App\Features\Admin\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Concerts\Support\ConcertStatus;
use App\Features\Media\Actions\ManageMediaCatalogue;
use App\Features\Media\Models\MediaAsset;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ConcertVideos
{
    public function listing(array $filters): array
    {
        $search = trim($filters['search'] ?? '');
        $events = SchedulingEvent::query()
            ->where('event_type', 'concert')->whereNull('cancelled_at')
            ->whereHas('concertBookingItem', fn ($item) => $item
                ->where('item_type', 'concert')->where('approval_status', 'approved')->whereNull('cancelled_at')
                ->whereHas('booking', fn ($booking) => $booking->where('wants_concert_videography', true)
                    ->whereNotIn('status', ['cancelled', 'declined'])))
            ->when($search !== '', fn ($q) => $q->where(fn ($match) => $match
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('studio', fn ($studio) => $studio->where('name', 'like', "%{$search}%"))
                ->orWhereHas('concertBookingItem', fn ($item) => $item->where('title', 'like', "%{$search}%")
                    ->orWhere('venue_name', 'like', "%{$search}%"))))
            ->when($filters['studio'] ?? null, fn ($q, $uuid) => $q->whereHas('studio', fn ($s) => $s->where('uuid', $uuid)))
            ->with(['studio', 'concertBookingItem.concert', 'concertDirectorReview',
                'latestConcertVideoBatch' => fn ($batch) => $batch->withCount(['files', 'files as verified_count' => fn ($q) => $q->whereNotNull('verified_at')])]);

        match ($filters['upload'] ?? '') {
            'waiting' => $events->doesntHave('latestConcertVideoBatch'),
            'started' => $events->whereHas('latestConcertVideoBatch', fn ($q) => $q->whereNull('completed_at')),
            'complete' => $events->whereHas('latestConcertVideoBatch', fn ($q) => $q->whereNotNull('completed_at')),
            'missing' => $events->doesntHave('concertBookingItem.concert'),
            default => null,
        };

        $events = $events->orderByDesc('event_date')->orderByDesc('id')->paginate(25)->withQueryString();
        foreach ($events as $event) {
            $item = $event->concertBookingItem;
            $item->concert?->setRelation('bookingItem', $item);
        }

        return ['events' => $events, 'filters' => $filters, 'studios' => Studio::orderBy('name')->get()];
    }

    public function history(array $filters): array
    {
        $concerts = Concert::query()->whereDoesntHave('bookingItem.schedulingEvent')
            ->with('studio')->withCount('mediaCollections')
            ->when($filters['search'] ?? null, fn (Builder $query, $search) => $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")->orWhere('venue_name', 'like', "%{$search}%")))
            ->when($filters['studio'] ?? null, fn ($q, $uuid) => $q->whereHas('studio', fn ($s) => $s->where('uuid', $uuid)))
            ->orderByDesc('event_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return ['concerts' => $concerts, 'filters' => $filters, 'studios' => Studio::orderBy('name')->get()];
    }

    public function detail(Concert $concert): array
    {
        $item = $concert->bookingItem;
        $event = $item?->schedulingEvent;
        abort_unless($event && $event->event_type->value === 'concert' && ! $event->cancelled_at
            && $event->studio_id === $concert->studio_id && ! $item->cancelled_at && $item->approval_status === 'approved'
            && $item->item_type->value === 'concert' && $item->booking?->wants_concert_videography
            && ! in_array($item->booking->status->value, ['cancelled', 'declined'], true), 404);

        $event->setRelation('concertBookingItem', $item);
        $item->setRelation('concert', $concert);
        $data = app(ConcertDirectorReviews::class)->page($event);
        $uploads = $data['uploads'];
        $videos = MediaAsset::whereIn('id', $uploads['deliveryFiles']->pluck('media_asset_id'))
            ->where('media_type', 'video')->whereHas('collection', fn ($q) => $q->where('concert_id', $concert->id)->where('media_type', 'video'))
            ->with('collection')->orderBy('sort_order')->orderBy('id')->get();
        $released = $uploads['batch']?->completed_at && $data['review']->released_at && $data['review']->released_batch_id === $uploads['batch']->id;

        return compact('concert', 'event', 'item', 'uploads', 'videos', 'released') + $data;
    }

    public function playlist(Concert $concert): array
    {
        $data = $this->detail($concert);
        abort_unless($data['uploads']['batch']?->completed_at, 404);
        $assets = $data['videos']->filter(fn (MediaAsset $asset) => $asset->verified_at && $asset->status->value === 'available'
            && (! $data['released'] || ($asset->is_visible && $asset->collection->status->value === 'published')))->values();
        $collections = $assets->groupBy('media_collection_id')->map(fn ($group) => $group->first()->collection->setRelation('assets', $group));
        $urls = $assets->mapWithKeys(fn (MediaAsset $asset) => [$asset->uuid => route('admin.concerts.preview', [$concert, $asset])]);

        return compact('concert', 'assets', 'collections') + ['canStream' => true, 'canDownload' => false, 'playbackUrls' => $urls, 'streamUrls' => $urls];
    }

    public function legacyEditor(Concert $concert): array
    {
        $concert->load(['mediaCollections' => fn ($query) => $query->where('media_type', 'video')->orderBy('sort_order')->orderBy('id'),
            'mediaCollections.assets' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')]);

        return ['concert' => $concert, 'studios' => Studio::orderBy('name')->get(), 'statuses' => ConcertStatus::cases()];
    }

    public function checkVideo(array $data, MediaAsset $asset): void
    {
        abort_unless($data['uploads']['batch']?->completed_at && $data['videos']->contains($asset)
            && $asset->verified_at && $asset->status->value === 'available', 404);
    }

    public function update(Concert $concert, MediaAsset $asset, array $fields, User $actor): void
    {
        DB::transaction(function () use ($concert, $asset, $fields, $actor): void {
            SchedulingEvent::whereKey($concert->bookingItem?->scheduling_event_id)->lockForUpdate()->firstOrFail();
            $data = $this->detail($concert);
            $this->checkVideo($data, $asset);
            if (isset($fields['is_visible'])) {
                abort_unless($data['released'] && $asset->collection->status->value === 'published', 409);
            }
            app(ManageMediaCatalogue::class)->updateAsset($asset, $actor, $fields);
        });
    }

    public function availability(Concert $concert, array $fields, User $actor): void
    {
        abort_unless($this->detail($concert)['released'], 409);
        $concert->update($fields + ['updated_by_user_id' => $actor->id]);
    }
}
