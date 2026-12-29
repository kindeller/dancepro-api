<?php

namespace App\Features\Scheduling\Actions;

use App\Features\Scheduling\Models\CrewNotification;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Services\AssignmentReviewChanges;

class ResetAssignmentAcknowledgements
{
    public function __construct(private readonly AssignmentReviewChanges $reviewChanges) {}

    public function captureEvent(SchedulingEvent $event): array
    {
        return $this->reviewChanges->captureEvent($event);
    }

    public function execute(SchedulingEvent $event, string $reason, array $before = []): void
    {
        $event->load('shifts.assignments.crewProfile');
        $after = $this->reviewChanges->captureEvent($event);
        foreach ($event->shifts->flatMap->assignments->where('status', 'published') as $assignment) {
            $this->reviewChanges->record($assignment, $before[$assignment->id] ?? [], $reason, $after[$assignment->id] ?? []);
            $assignment->update(['acknowledgement_status' => 'reset_by_material_change', 'acknowledged_at' => null, 'notified_at' => now()]);
            CrewNotification::query()->create(['user_id' => $assignment->crewProfile->user_id, 'type' => 'shift_changed', 'title' => 'Important shift details updated', 'message' => "{$event->name}: {$reason}. Please review and acknowledge the shift again.", 'destination_type' => 'assignment', 'destination_id' => $assignment->uuid]);
        }
        if ($event->roster_status !== 'draft') {
            $event->update(['roster_status' => 'changed']);
        }
    }
}
