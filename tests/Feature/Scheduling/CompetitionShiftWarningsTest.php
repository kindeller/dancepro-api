<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Services\CompetitionShiftWarnings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompetitionShiftWarningsTest extends TestCase
{
    use RefreshDatabase;

    public function test_consecutive_half_days_warn_across_roles_events_and_publication_status(): void
    {
        $profile = CrewProfile::factory()->create();
        $role = CrewRole::factory()->create();
        $otherRole = CrewRole::factory()->create();
        $event = SchedulingEvent::create(['name' => 'Weekend comp', 'event_type' => 'competition', 'event_date' => '2026-11-06']);
        $nextEvent = SchedulingEvent::create(['name' => 'Another comp', 'event_type' => 'competition', 'event_date' => '2026-11-07']);
        $assign = function ($event, $date, $period, $role, $status = 'draft') use ($profile) {
            return $event->shifts()->create(['shift_date' => $date, 'period' => $period])->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => $status]);
        };
        $friday = $assign($event, '2026-11-06', 'afternoon', $role, 'published');
        $saturday = $assign($nextEvent, '2026-11-07', 'morning', $otherRole);
        $saturdayAfternoon = $assign($nextEvent, '2026-11-07', 'afternoon', $role);
        $gap = $assign($event, '2026-11-09', 'morning', $role);
        $concert = SchedulingEvent::create(['name' => 'Concert', 'event_type' => 'concert', 'event_date' => '2026-11-09']);
        $concertAssignment = $assign($concert, '2026-11-09', 'afternoon', $role);
        $cancelled = SchedulingEvent::create(['name' => 'Cancelled comp', 'event_type' => 'competition', 'event_date' => '2026-11-09', 'cancelled_at' => now()]);
        $cancelledAssignment = $assign($cancelled, '2026-11-09', 'afternoon', $role);
        $warnings = app(CompetitionShiftWarnings::class)->consecutiveAssignments();
        foreach ([$friday, $saturday, $saturdayAfternoon] as $assignment) {
            $this->assertArrayHasKey($assignment->id, $warnings);
        }
        foreach ([$gap, $concertAssignment, $cancelledAssignment] as $assignment) {
            $this->assertArrayNotHasKey($assignment->id, $warnings);
        }
    }

    public function test_orange_caution_is_only_rendered_for_draft_assignments(): void
    {
        $profile = CrewProfile::factory()->create();
        $role = CrewRole::factory()->create();
        $event = SchedulingEvent::create(['name' => 'Draft warning', 'event_type' => 'competition', 'event_date' => '2026-11-06']);
        $event->roleRequirements()->create(['crew_role_id' => $role->id]);
        foreach (['morning', 'afternoon'] as $period) {
            $event->shifts()->create(['shift_date' => '2026-11-06', 'period' => $period])->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => 'draft']);
        }
        $this->actingAs(User::factory()->staff()->create())->get(route('admin.scheduling-events.index'))
            ->assertOk()->assertSee('assignment-cell assignment-caution', false);
        $event->shifts->each(fn ($shift) => $shift->assignments()->update(['status' => 'published']));
        $this->get(route('admin.scheduling-events.index'))->assertOk()->assertDontSee('assignment-cell assignment-caution', false);
    }
}
