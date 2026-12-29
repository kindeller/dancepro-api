<?php

namespace App\Features\Customers\Services;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;

class CustomerMobileRecommendations
{
    public function __construct(private readonly CustomerRecommendedMedia $recommendations, private readonly RecommendationUnread $unread) {}

    public function events(User $user, string $filter): array
    {
        $counts = $this->unread->counts($user);
        $cards = $this->recommendations->eventCards($this->recommendations->forUser($user))[$filter];

        return ['filter' => $filter, 'unread' => $counts, 'events' => collect($cards)->map(fn ($c) => [
            'uuid' => $c['event']->uuid, 'title' => $c['event']->name, 'date' => $c['event']->event_date?->toDateString(),
            'registered' => $c['registered'], 'unread_count' => count($counts['events'][$c['event']->uuid] ?? []),
            'thumbnail_url' => $c['photo'] ? route('api.v1.customer.recommendations.thumbnail', [$c['event'], $c['coverRoutine'], $c['photo']]) : null])->all()];
    }

    public function routines(User $user, SchedulingEvent $event, string $filter): array
    {
        abort_unless(app(CustomerCompetitionAccess::class)->allows($user, $event), 403);
        $page = $this->recommendations->forEvent($user, $event, $filter);
        $unread = $this->unread->counts($user)['events'][$event->uuid] ?? [];

        return ['event_uuid' => $event->uuid, 'filter' => $filter, 'routines' => collect($page['routines'])->map(fn ($r) => [
            'uuid' => $r['uuid'], 'label' => $r['label'], 'section' => $r['section'] ?? null, 'day' => $r['day'] ?? null,
            'unread' => in_array($r['uuid'], $unread),
            'thumbnail_url' => ! empty($r['cover_uuid']) ? route('api.v1.customer.competitions.image', ['schedulingEvent' => $event, 'photo' => $r['cover_uuid'], 'size' => 'thumbnail']) : null, 'gallery_url' => route('api.v1.customer.competitions.show', ['schedulingEvent' => $event, 'folder' => $r['uuid']])])->all()];
    }
}
