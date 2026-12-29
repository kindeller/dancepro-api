<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class CustomerMobileConcertGallery
{
    public function __construct(private readonly CustomerConcertGallery $gallery, private readonly CustomerMobileEventCards $cards, private readonly PhotoDeliveryUrls $images) {}

    public function browse(User $user, Concert $concert, ?string $folder, ?string $group): array
    {
        $data = $this->gallery->browse($user, $concert, $folder, $group);
        $children = $data['selected'] ? collect() : $this->releasedCollections($data['collections'])->map(fn ($collection) => [
            'uuid' => $collection->uuid, 'label' => $collection->name, 'kind' => 'album',
            'event' => $this->event($collection->concert),
            'thumbnail_url' => $this->thumbnail($concert, $collection->galleryFolderCoverAsset()), 'photo_count' => (int) $collection->visible_photo_count]);
        $photos = $data['photos'];
        $selectedConcert = $data['selected']?->concert ?? $concert;
        $owned = app(CustomerConcertPhotoCart::class)->ownedAssetIds($user)->flip();
        $photoGallery = $this->cards->photoGallery($user, $concert);

        return ['event' => $this->event($selectedConcert),
            'requested_event' => $this->event($concert),
            'photo_gallery' => $photoGallery,
            'thumbnail_url' => $this->cards->cover($user, $concert, 'concert'),
            'photo_count' => $photoGallery['type'] === 'external' ? null : ($photos?->total() ?? $children->sum('photo_count')),
            'selected' => $data['selected'] ? ['uuid' => $data['selected']->uuid, 'label' => $data['selected']->name, 'event' => $this->event($selectedConcert)] : null,
            'group_uuid' => $data['selectedGroup']?->uuid, 'children' => $children->values()->all(),
            'photos' => $photos ? collect($photos->items())->map(fn ($asset) => [
                'uuid' => $asset->uuid, 'is_owned' => $owned->has($asset->id),
                'thumbnail_url' => $this->images->concert($concert, $asset, 'thumbnail'),
                'preview_url' => $this->images->concert($concert, $asset, 'preview'),
            ])->all() : [], 'page' => $photos?->currentPage(), 'last_page' => $photos?->lastPage(),
            'commerce' => $photoGallery['type'] === 'native' ? app(CustomerMobileProducts::class)->concert($user, $concert, $data['selected']) : null,
            'has_video' => $data['concertVideoUrl'] !== null,
            'video_url' => $data['concertVideoUrl'] !== null ? route('api.v1.customer.concerts.show', $selectedConcert) : null];
    }

    private function releasedCollections(Collection $collections): Collection
    {
        return $collections->filter(fn ($collection) => $collection->media_type->value === 'photo'
            && $collection->status->value === 'published' && $collection->published_at
            && in_array($collection->visibility->value, ['customer', 'public'], true));
    }

    private function event(Concert $concert): array
    {
        return ['uuid' => $concert->uuid, 'kind' => 'concert', 'title' => $concert->name, 'date' => $concert->event_date?->toDateString()]
            + $this->cards->studio($concert);
    }

    private function thumbnail(Concert $concert, ?MediaAsset $asset): ?string
    {
        return $asset ? $this->images->concert($concert, $asset, 'cover') : $concert->studio?->logoUrl();
    }
}
