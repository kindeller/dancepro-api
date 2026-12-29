<?php

namespace App\Features\Operations\Services;

use App\Features\Scheduling\Models\SchedulingShiftAssignment;
use App\Features\Scheduling\Support\SchedulingEventType;
use App\Features\Scheduling\Support\ShiftPeriod;

class PreStartChecksRequired
{
    public function forAssignment(SchedulingShiftAssignment $assignment): bool
    {
        $assignment->loadMissing('shift.schedulingEvent');
        $shift = $assignment->shift;

        if ($shift->schedulingEvent->event_type !== SchedulingEventType::Competition || $shift->period !== ShiftPeriod::Afternoon) {
            return true;
        }

        return ! $shift->schedulingEvent->shifts()
            ->whereDate('shift_date', $shift->shift_date)
            ->where('period', ShiftPeriod::Morning->value)
            ->exists();
    }
}
