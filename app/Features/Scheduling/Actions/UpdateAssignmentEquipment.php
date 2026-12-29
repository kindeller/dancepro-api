<?php

namespace App\Features\Scheduling\Actions;

use App\Features\Scheduling\Models\CrewNotification;
use App\Features\Scheduling\Models\SchedulingShiftAssignment;
use App\Features\Scheduling\Services\AssignmentReviewChanges;
use App\Features\Scheduling\Support\AssignmentEquipmentItems;

class UpdateAssignmentEquipment
{
    public function __construct(private readonly AssignmentReviewChanges $reviewChanges) {}

    public function execute(SchedulingShiftAssignment $assignment, string $itemCode, bool $isBringing, bool $isTaking, ?string $otherNotes): void
    {
        $assignment->loadMissing(['shift.schedulingEvent', 'crewProfile']);
        $event = $assignment->shift->schedulingEvent;

        $before = in_array($itemCode, AssignmentEquipmentItems::MEDIA_CODES, true) ? [] : $this->reviewChanges->snapshot($assignment);
        $otherNotes = filled($otherNotes) ? trim($otherNotes) : null;
        if (! $isBringing && ! $isTaking && $otherNotes === null) {
            $changed = $assignment->equipmentResponsibilities()->where('item_code', $itemCode)->delete() > 0;
        } else {
            $responsibility = $assignment->equipmentResponsibilities()->updateOrCreate(['item_code' => $itemCode], ['is_bringing' => $isBringing, 'is_taking' => $isTaking, 'other_notes' => $otherNotes]);
            $changed = $responsibility->wasRecentlyCreated || $responsibility->wasChanged(['is_bringing', 'is_taking', 'other_notes']);
        }

        if ($changed && $assignment->status === 'published' && ! in_array($itemCode, AssignmentEquipmentItems::MEDIA_CODES, true)) {
            $this->reviewChanges->record($assignment, $before, 'Equipment responsibility changed');
            $assignment->update(['acknowledgement_status' => 'reset_by_material_change', 'acknowledged_at' => null, 'notified_at' => now()]);
            $event->update(['roster_status' => 'changed']);
            CrewNotification::query()->create(['user_id' => $assignment->crewProfile->user_id, 'type' => 'shift_changed', 'title' => 'Equipment responsibility updated', 'message' => "{$event->name}: your equipment responsibility changed. Please review and acknowledge the shift again.", 'destination_type' => 'assignment', 'destination_id' => $assignment->uuid]);
        }
    }
}
