<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Actions\SaveSchedulingEvent;
use App\Features\Scheduling\Actions\UpdateAssignmentEquipment;
use App\Features\Scheduling\Actions\UpdateSchedulingShiftTimes;
use App\Features\Scheduling\Actions\UpdateShiftRequirements;
use App\Features\Scheduling\Actions\UpdateTeamLeader;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Models\SchedulingShiftAssignment;
use App\Features\Venues\Models\Venue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignmentReviewChangesTest extends TestCase
{
    use RefreshDatabase;

    public function test_time_changes_coalesce_and_are_visible_until_acknowledged(): void
    {
        $assignment = $this->assignment();
        $shift = $assignment->shift;
        app(UpdateSchedulingShiftTimes::class)->execute($shift, '09:00', '13:00');
        app(UpdateSchedulingShiftTimes::class)->execute($shift->fresh(), '10:00', '14:00');
        $changes = $assignment->fresh()->acknowledgement_changes;
        $this->assertSame('7:15 am', $changes['arrival']['before']);
        $this->assertSame('9:15 am', $changes['arrival']['after']);
        $this->assertSame('8:00 am', $changes['start']['before']);
        $this->assertSame('10:00 am', $changes['start']['after']);
        $this->assertCount(3, $changes);
        $user = $assignment->crewProfile->user;
        $this->actingAs($user)->get(route('crew.availability.index', ['view' => 'acknowledge']))->assertOk()->assertSee('Changes to review')->assertSee('7:15 am')->assertSee('9:15 am');
        $this->get(route('crew.assignments.show', $assignment))->assertOk()->assertSee('Changes to review')->assertSee('Acknowledge shift');
        $this->post(route('crew.assignments.acknowledge', $assignment))->assertRedirect();
        $this->assertNull($assignment->fresh()->acknowledgement_changes);
        $this->get(route('crew.assignments.show', $assignment))->assertOk()->assertDontSee('aria-label="Changes to review"', false);
    }

    public function test_equipment_changes_are_listed_but_media_edits_do_not_add_review_items(): void
    {
        $assignment = $this->assignment();
        app(UpdateAssignmentEquipment::class)->execute($assignment, 'video_1', true, false, null);
        $changes = $assignment->fresh()->acknowledgement_changes;
        $this->assertSame('None', $changes['equipment_video_1']['before']);
        $this->assertSame('Bring', $changes['equipment_video_1']['after']);
        app(UpdateAssignmentEquipment::class)->execute($assignment->fresh(), 'photos', false, true, 'Take to office');
        $this->assertSame($changes, $assignment->fresh()->acknowledgement_changes);
        app(UpdateAssignmentEquipment::class)->execute($assignment->fresh(), 'video_1', false, true, null);
        $this->assertSame('None', $assignment->fresh()->acknowledgement_changes['equipment_video_1']['before']);
        $this->assertSame('Take', $assignment->fresh()->acknowledgement_changes['equipment_video_1']['after']);
        app(UpdateAssignmentEquipment::class)->execute($assignment->fresh(), 'video_1', false, false, null);
        $this->assertNull($assignment->fresh()->acknowledgement_changes);
    }

    public function test_setup_and_team_leader_changes_have_clear_labels(): void
    {
        $assignment = $this->assignment();
        $profile = $assignment->crewProfile;
        $role = CrewRole::firstOrCreate(['code' => 'team-leader'], ['name' => 'Team Leader', 'is_active' => true]);
        $profile->roles()->attach($role->id, ['status' => 'approved']);
        app(UpdateShiftRequirements::class)->execute($assignment->shift, true, false);
        app(UpdateTeamLeader::class)->execute($assignment->shift->fresh(), $profile, true);
        $changes = $assignment->fresh()->acknowledgement_changes;
        $this->assertSame('No', $changes['setup']['before']);
        $this->assertSame('Yes', $changes['setup']['after']);
        $this->assertSame('None', $changes['leader']['before']);
        $this->assertSame($profile->preferred_name, $changes['leader']['after']);
    }

    public function test_date_and_venue_changes_are_captured_before_event_save(): void
    {
        $assignment = $this->assignment();
        $event = $assignment->shift->schedulingEvent;
        $venue = Venue::create(['name' => 'New Theatre']);
        $date = $assignment->shift->shift_date->copy()->addDay();
        app(SaveSchedulingEvent::class)->execute(['name' => $event->name, 'venue_id' => $venue->id, 'event_date' => $date->toDateString(), 'roles' => [$assignment->role->code], 'shifts' => [['uuid' => $assignment->shift->uuid, 'shift_date' => $date->toDateString(), 'period' => 'morning', 'requires_setup' => false, 'requires_set_down' => false]]], $event);
        $changes = $assignment->fresh()->acknowledgement_changes;
        $this->assertSame('TBC', $changes['venue']['before']);
        $this->assertSame('New Theatre', $changes['venue']['after']);
        $this->assertSame($date->format('D j M Y'), $changes['date']['after']);
    }

    private function assignment(): SchedulingShiftAssignment
    {
        $profile = CrewProfile::factory()->for(User::factory()->crew()->create())->create();
        $role = CrewRole::firstOrCreate(['code' => 'competition-videographer'], ['name' => 'Competition Videographer V', 'is_active' => true]);
        $event = SchedulingEvent::create(['name' => 'Change review comp', 'event_type' => 'competition', 'event_date' => today()->addMonth(), 'roster_status' => 'published']);
        $event->roleRequirements()->create(['crew_role_id' => $role->id]);
        $date = $event->event_date->toDateString();
        $shift = $event->shifts()->create(['shift_date' => $date, 'period' => 'morning', 'starts_at' => $date.' 08:00', 'posted_arrival_at' => $date.' 07:15', 'estimated_finish_at' => $date.' 12:00']);

        return $shift->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => 'published', 'acknowledgement_status' => 'acknowledged', 'acknowledged_at' => now()]);
    }
}
