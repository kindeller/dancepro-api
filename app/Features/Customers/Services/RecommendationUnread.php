<?php

namespace App\Features\Customers\Services;

use App\Features\Customers\Models\CustomerEngagementEvent;
use App\Features\Media\Models\MediaCollection;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;

class RecommendationUnread
{
    public function counts(User $user): array
    {
        $cacheKey = 'recommendation_unread_'.$user->id;
        if (request()->attributes->has($cacheKey)) {
            return request()->attributes->get($cacheKey);
        }
        $recommendations = app(CustomerRecommendedMedia::class)->forUser($user);
        $seen = CustomerEngagementEvent::where('user_id', $user->id)->where('event_kind', 'competition')
            ->where('action', 'recommendation_seen')->get(['event_uuid', 'subject_uuid'])
            ->mapWithKeys(fn ($entry) => [$entry->event_uuid.':'.$entry->subject_uuid => true]);
        $matches = collect([...$recommendations['dancers'], ...$recommendations['studios']]);
        $eventUuids = $matches->pluck('event.uuid', 'event.id');
        $videos = MediaCollection::with('assets')->whereIn('competition_id', $eventUuids->keys())
            ->where('media_type', 'video')->where('status', 'published')->where('visibility', 'customer')->get()
            ->filter(fn ($collection) => $collection->assets->isNotEmpty() && $collection->assets->every(fn ($asset) => $asset->status->value === 'available' && $asset->is_visible && $asset->verified_at))
            ->mapWithKeys(fn ($collection) => [$eventUuids->get($collection->competition_id).':'.($collection->metadata['item_uuid'] ?? '') => true]);
        $events = $matches->filter(fn ($entry) => $entry['photo'] !== null || $videos->has($entry['event']->uuid.':'.$entry['routine']['uuid']))->unique(fn ($entry) => $entry['event']->uuid.':'.$entry['routine']['uuid'])
            ->reject(fn ($entry) => $seen->has($entry['event']->uuid.':'.$entry['routine']['uuid']))
            ->groupBy('event.uuid')->map(fn ($entries) => $entries->pluck('routine.uuid')->values()->all())->all();
        $counts = ['events' => $events, 'total' => array_sum(array_map('count', $events))];
        request()->attributes->set($cacheKey, $counts);

        return $counts;
    }

    public function markSeen(User $user, SchedulingEvent $event, array $uuids): array
    {
        if (! request()->attributes->has('support_session')) {
            abort_unless(app(CustomerCompetitionAccess::class)->allows($user, $event), 403);
            $allowed = collect(app(CustomerRecommendedMedia::class)->forEvent($user, $event, 'all')['routines'])->pluck('uuid');
            foreach (array_intersect($uuids, $allowed->all()) as $uuid) {
                CustomerEngagementEvent::firstOrCreate(['user_id' => $user->id, 'event_kind' => 'competition',
                    'event_uuid' => $event->uuid, 'action' => 'recommendation_seen', 'subject_uuid' => $uuid],
                    ['occurred_at' => now(), 'metadata' => []]);
            }
            request()->attributes->remove('recommendation_unread_'.$user->id);
        }

        return $this->counts($user);
    }
}
