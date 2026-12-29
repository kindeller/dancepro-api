<?php

namespace App\Features\Programmes\Services;

use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;

class PhotoContributionScope
{
    /** Active items mapped to the photographer's current assignment identities. */
    public function items(ProgrammeUploadPlan $plan, array $person, SchedulingEvent $event): array
    {
        $nodes = collect(app(CompetitionProgrammeNodes::class)->nodes($plan))->keyBy(fn ($node) => strtolower($node['uuid']));
        $event->loadMissing('shifts');
        $eventDates = $event->shifts->map(fn ($shift) => $shift->shift_date->format('Y-m-d'));
        $items = [];
        foreach ($nodes as $uuid => $node) {
            if ($node['kind'] !== 'item' || ($node['item_kind'] ?? null) === 'break' || ($node['merged_into_uuid'] ?? null) !== null) {
                continue;
            }
            $shifts = collect($person['shifts']);
            $unscheduledDay = false;
            if ($plan->snapshot['event_type'] === 'competition') {
                $section = $nodes->get(strtolower($node['parent_uuid'] ?? ''));
                $day = $nodes->get(strtolower($section['parent_uuid'] ?? ''));
                $shifts = $shifts->where('date', $day['date'] ?? null);
                $unscheduledDay = ! $eventDates->contains($day['date'] ?? null);
            }
            // Imported or historical programme days still need all configured photo roles.
            if ($shifts->isNotEmpty() || $unscheduledDay) {
                $items[$uuid] = $shifts->pluck('assignment_uuid')->sort()->values()->all();
            }
        }

        return $items;
    }
}
