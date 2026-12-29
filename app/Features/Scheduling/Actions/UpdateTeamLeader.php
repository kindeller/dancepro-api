<?php

namespace App\Features\Scheduling\Actions;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Scheduling\Models\SchedulingShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateTeamLeader
{
    public function __construct(private readonly ResetAssignmentAcknowledgements $resetAcknowledgements) {}

    public function execute(SchedulingShift $shift, CrewProfile $crewProfile, bool $selected): void
    {
        $shift->loadMissing('schedulingEvent');
        DB::transaction(function () use ($shift, $crewProfile, $selected): void {
            SchedulingShift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            $assignment = $shift->assignments()->where('crew_profile_id', $crewProfile->id)->first();
            if ($selected && $assignment === null) {
                throw ValidationException::withMessages(['team_leader' => 'Pencil this crew member into a technical role first.']);
            }
            if ($selected && ! $crewProfile->canLeadShift($shift->shift_date)) {
                throw ValidationException::withMessages(['team_leader' => 'This crew member needs an approved Team Leader role in their crew profile.']);
            }
            if ($selected && $shift->assignments()->where('is_team_leader', true)->where('crew_profile_id', '!=', $crewProfile->id)->exists()) {
                throw ValidationException::withMessages(['team_leader' => 'Untick the current Team Leader before selecting another crew member.']);
            }
            if ($assignment === null || $assignment->is_team_leader === $selected) {
                return;
            }
            $before = $this->resetAcknowledgements->captureEvent($shift->schedulingEvent);
            $assignment->update(['is_team_leader' => $selected]);
            if ($shift->schedulingEvent->roster_status !== 'draft') {
                $this->resetAcknowledgements->execute($shift->schedulingEvent, 'The Team Leader responsibility changed', $before);
            }
        });
    }
}
