<?php

namespace App\Features\Scheduling\Services;

use App\Features\Scheduling\Models\SchedulingShiftAssignment;
use App\Features\Scheduling\Support\SchedulingEventType;
use App\Features\Scheduling\Support\ShiftPeriod;
use Carbon\CarbonImmutable;

class CompetitionShiftWarnings
{
    /** @return array<int, bool> Assignment IDs in consecutive half-day slots. */
    public function consecutiveAssignments(): array
    {
        $assignments = SchedulingShiftAssignment::query()
            ->whereIn('status', ['draft', 'published'])
            ->whereHas('shift.schedulingEvent', fn ($events) => $events->where('event_type', SchedulingEventType::Competition)->whereNull('cancelled_at'))
            ->with('shift')->get();
        $warnings = [];
        foreach ($assignments->groupBy('crew_profile_id') as $crewAssignments) {
            $slots = [];
            foreach ($crewAssignments as $assignment) {
                $shift = $assignment->shift;
                if ($shift->period === null || $shift->shift_date === null) {
                    continue;
                }
                $day = (int) (CarbonImmutable::parse($shift->shift_date->toDateString(), 'UTC')->getTimestamp() / 86400);
                $slot = $day * 2 + ($shift->period === ShiftPeriod::Afternoon ? 1 : 0);
                $slots[$slot][] = $assignment->id;
            }
            foreach ($slots as $slot => $ids) {
                if (isset($slots[$slot + 1])) {
                    foreach (array_merge($ids, $slots[$slot + 1]) as $id) {
                        $warnings[$id] = true;
                    }
                }
            }
        }

        return $warnings;
    }
}
