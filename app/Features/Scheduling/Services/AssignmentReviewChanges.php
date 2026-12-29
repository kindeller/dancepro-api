<?php

namespace App\Features\Scheduling\Services;

use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Models\SchedulingShiftAssignment;
use App\Features\Scheduling\Support\AssignmentEquipmentItems;

class AssignmentReviewChanges
{
    private const RELATIONS = ['role', 'equipmentResponsibilities', 'shift.assignments.crewProfile.user', 'shift.schedulingEvent.venue', 'shift.schedulingEvent.roleRequirements.crewRole'];

    public function captureEvent(SchedulingEvent $event): array
    {
        return SchedulingShiftAssignment::query()->whereHas('shift', fn ($query) => $query->where('scheduling_event_id', $event->id))
            ->with(self::RELATIONS)->get()->mapWithKeys(fn ($assignment) => [$assignment->id => $this->snapshotLoaded($assignment)])->all();
    }

    public function snapshot(SchedulingShiftAssignment $assignment): array
    {
        return $this->snapshotLoaded($assignment->fresh(self::RELATIONS));
    }

    private function snapshotLoaded(SchedulingShiftAssignment $assignment): array
    {
        $shift = $assignment->shift;
        $event = $shift->schedulingEvent;
        $leader = $shift->assignments->firstWhere('is_team_leader', true)?->crewProfile;
        $time = fn ($value) => $value === null ? 'TBC' : $value->format($value->isSameDay($shift->shift_date) ? 'g:i a' : 'D j M, g:i a');
        $fields = [
            'event' => ['Event', $event->name],
            'date' => ['Date', $shift->shift_date->format('D j M Y')],
            'period' => ['Shift', $shift->period ? ucfirst($shift->period->value) : 'Concert'],
            'venue' => ['Venue', $event->venue?->name ?: 'TBC'],
            'role' => ['Your role', $assignment->role->name],
            'roles' => ['Event roles', $event->roleRequirements->pluck('crewRole.name')->sort()->join(', ') ?: 'None'],
            'arrival' => ['Arrival', $time($shift->posted_arrival_at)],
            'start' => ['Start', $time($shift->starts_at)],
            'finish' => ['Finish', $time($shift->estimated_finish_at)],
            'setup' => ['Setup required', $shift->requires_setup ? 'Yes' : 'No'],
            'set_down' => ['Set down required', $shift->requires_set_down ? 'Yes' : 'No'],
            'leader' => ['Team Leader', $leader?->preferred_name ?: ($leader?->user?->name ?: 'None')],
        ];
        foreach (array_diff(array_keys(AssignmentEquipmentItems::all()), AssignmentEquipmentItems::MEDIA_CODES) as $code) {
            $item = $assignment->equipmentResponsibilities->firstWhere('item_code', $code);
            $value = $item ? collect([$item->is_bringing ? 'Bring' : null, $item->is_taking ? 'Take' : null, $item->other_notes])->filter()->join(' · ') : 'None';
            $fields['equipment_'.$code] = [AssignmentEquipmentItems::all()[$code][1], $value ?: 'None'];
        }

        return $fields;
    }

    public function record(SchedulingShiftAssignment $assignment, array $before, string $reason, ?array $after = null): void
    {
        $pending = $assignment->acknowledgement_changes ?? [];
        $changed = false;
        foreach ($after ?? $this->snapshot($assignment) as $key => [$label, $value]) {
            if (! isset($before[$key]) || $before[$key][1] === $value) {
                continue;
            }
            $changed = true;
            $old = $pending[$key]['before'] ?? $before[$key][1];
            if ($old === $value) {
                unset($pending[$key]);
            } else {
                $pending[$key] = ['label' => $label, 'before' => $old, 'after' => $value];
            }
        }
        // Existing event-wide reminders may affect a shift whose own fields did
        // not change. Explain the reason without inventing before/after values.
        if (! $changed) {
            $pending['event_update'] = ['label' => 'Event update', 'before' => null, 'after' => $reason];
        }
        $assignment->update(['acknowledgement_changes' => $pending ?: null]);
    }
}
