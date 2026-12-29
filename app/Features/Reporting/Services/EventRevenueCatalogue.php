<?php

namespace App\Features\Reporting\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Support\Collection;

class EventRevenueCatalogue
{
    public function events(string $kind): Collection
    {
        return $kind === 'concert'
            ? Concert::query()->withTrashed()->with('studio', 'bookingItem.schedulingEvent')->get()->map(fn (Concert $concert): array => $this->concert($concert))
            : SchedulingEvent::query()->where('event_type', 'competition')->get()->map(fn (SchedulingEvent $event): array => $this->competition($event));
    }

    public function find(string $kind, string $uuid): array
    {
        abort_unless(in_array($kind, ['competition', 'concert'], true), 404);

        return $kind === 'concert'
            ? $this->concert(Concert::query()->withTrashed()->with('studio', 'bookingItem.schedulingEvent')->where('uuid', $uuid)->firstOrFail())
            : $this->competition(SchedulingEvent::query()->where('event_type', 'competition')->where('uuid', $uuid)->firstOrFail());
    }

    private function competition(SchedulingEvent $event): array
    {
        return ['kind' => 'competition', 'uuid' => $event->uuid, 'name' => $event->name, 'studio' => null,
            'date' => $event->event_date, 'end_date' => null, 'scheduling_event' => $event];
    }

    private function concert(Concert $concert): array
    {
        return ['kind' => 'concert', 'uuid' => $concert->uuid, 'name' => $concert->eventName(), 'studio' => $concert->studio?->name,
            'date' => $concert->bookingItem?->event_date ?? $concert->event_date, 'end_date' => $concert->event_end_date,
            'scheduling_event' => $concert->bookingItem?->schedulingEvent, 'archived' => $concert->trashed()];
    }
}
