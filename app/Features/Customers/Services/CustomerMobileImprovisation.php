<?php

namespace App\Features\Customers\Services;

use App\Features\Scheduling\Models\SchedulingEvent;

class CustomerMobileImprovisation
{
    public function __construct(private readonly CustomerImprovisationRoutines $routines, private readonly PhotoDeliveryUrls $images) {}

    public function page(SchedulingEvent $event): array
    {
        $data = $this->routines->forEvent($event);

        return ['event' => ['uuid' => $event->uuid, 'title' => $data['title']],
            'grouping' => 'day_section', 'ordering' => 'programme',
            'routines' => collect($data['routines'])->map(fn ($routine, $index) => [
                'uuid' => $routine['uuid'], 'label' => $routine['label'],
                'position' => $index + 1, 'day_uuid' => $routine['day_uuid'], 'section_uuid' => $routine['section_uuid'],
                'day' => $routine['day'], 'section' => $routine['section'],
                'gallery_url' => route('api.v1.customer.competitions.show', ['schedulingEvent' => $event, 'folder' => $routine['uuid']]),
                'thumbnail_url' => ! empty($routine['cover_uuid']) ? $this->images->competition($event, $routine['cover_uuid'], 'cover') : $event->crewLogoUrl(),
            ])->values()->all()];
    }
}
