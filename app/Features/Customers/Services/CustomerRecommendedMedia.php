<?php

namespace App\Features\Customers\Services;

use App\Features\Families\Services\FamilyAccess;
use App\Features\Families\Services\FamilyGalleryAccess;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;

class CustomerRecommendedMedia
{
    public function __construct(private readonly CustomerDancerRoutines $dancers, private readonly CustomerStudioRoutines $studios) {}

    public function forUser(User $user): array
    {
        $cacheKey = 'customer_recommendations_'.$user->id;
        if (request()->attributes->has($cacheKey)) {
            return request()->attributes->get($cacheKey);
        }
        if (app(FamilyAccess::class)->dancers($user)->isEmpty()
            && ! app(FamilyGalleryAccess::class)->studios($user)->where(fn ($query) => $query->whereNotNull('access_verified_at')->orWhereNotNull('membership_confirmed_at'))->exists()) {
            $empty = ['dancers' => [], 'studios' => []];
            request()->attributes->set($cacheKey, $empty);

            return $empty;
        }
        $galleries = ProgrammePhotoGallery::whereIn('programme_upload_plan_id', ProgrammeUploadPlan::where('snapshot->event_type', 'competition')->select('id'))->get()->keyBy('scheduling_event_id');
        $events = SchedulingEvent::with('competitionContact')->whereIn('id', $galleries->keys())
            ->where('event_type', 'competition')->whereNull('cancelled_at')->orderByDesc('event_date')->get();
        $registered = app(FamilyGalleryAccess::class)->competitions($user)->whereNotNull('access_verified_at')
            ->whereIn('scheduling_event_id', $events->pluck('id'))->pluck('scheduling_event_id')->flip();
        $result = ['dancers' => [], 'studios' => []];

        foreach ($events as $event) {
            $gallery = $galleries->get($event->id);
            $groups = [
                'dancers' => $this->dancers->forEvent($user, $event)['routines'],
                'studios' => $this->studios->forEvent($user, $event)['routines'],
            ];
            $itemUuids = collect($groups)->flatten(1)->pluck('uuid')->unique();
            if ($itemUuids->isEmpty()) {
                continue;
            }
            $photos = ProgrammePhotoFile::inGallery($gallery)->whereIn('contributions.item_uuid', $itemUuids)
                ->addSelect('contributions.item_uuid')->orderBy('programme_photo_files.id')->get()->keyBy('item_uuid');

            foreach ($groups as $group => $routines) {
                foreach ($routines as $routine) {
                    $photo = $photos->get($routine['uuid']);
                    $result[$group][] = [
                        'event' => $event, 'routine' => $routine, 'photo' => $photo?->uuid,
                        'registered' => $registered->has($event->id),
                    ];
                }
            }
        }

        request()->attributes->set($cacheKey, $result);

        return $result;
    }

    public function allowsThumbnail(User $user, SchedulingEvent $event, string $itemUuid, string $photoUuid): bool
    {
        if (! $user->canAccessCustomer() || $event->event_type->value !== 'competition' || $event->cancelled_at !== null) {
            return false;
        }
        $gallery = ProgrammePhotoGallery::where('scheduling_event_id', $event->id)->first();
        if (! $gallery || ! ProgrammePhotoFile::inGallery($gallery)->where('contributions.item_uuid', $itemUuid)
            ->where('programme_photo_files.uuid', $photoUuid)->exists()) {
            return false;
        }

        return collect($this->dancers->forEvent($user, $event)['routines'])->contains('uuid', $itemUuid)
            || collect($this->studios->forEvent($user, $event)['routines'])->contains('uuid', $itemUuid);
    }

    public function eventCards(array $recommendations): array
    {
        $recommendations['all'] = [...$recommendations['dancers'], ...$recommendations['studios']];

        return collect($recommendations)->map(fn (array $routines) => collect($routines)
            ->groupBy('event.id')->map(function ($matches): array {
                $cover = $matches->first(fn (array $match) => $match['photo'] !== null) ?? $matches->first();

                return ['event' => $cover['event'], 'registered' => $cover['registered'],
                    'photo' => $cover['photo'], 'coverRoutine' => $cover['routine']['uuid']];
            })->sortByDesc(fn (array $card) => $card['event']->event_date?->timestamp ?? 0)->values()->all())->all();
    }

    public function forEvent(User $user, SchedulingEvent $event, string $filter): array
    {
        $dancers = $this->dancers->forEvent($user, $event);
        $studios = $filter === 'dancers' ? [] : $this->studios->forEvent($user, $event)['routines'];
        $routines = match ($filter) {
            'dancers' => $dancers['routines'],
            'studios' => $studios,
            default => [...$dancers['routines'], ...$studios],
        };

        return ['event' => $event, 'title' => $dancers['title'], 'recommendationFilter' => $filter,
            'routines' => collect($routines)->groupBy('uuid')->map(function ($matches): array {
                $routine = $matches->first();
                foreach ($matches as $match) {
                    if (isset($match['studio'])) {
                        $routine['studio'] = $match['studio'];
                    }
                    if (isset($match['dancers'])) {
                        $routine['dancers'] = $match['dancers'];
                    }
                }

                return $routine;
            })->values()->all()];
    }
}
