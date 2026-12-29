<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamLeaderEligibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligible_crowns_hide_and_return_for_competitions_and_concerts(): void
    {
        $staff = User::factory()->staff()->create();
        $leaderRole = CrewRole::firstOrCreate(['code' => 'team-leader'], ['name' => 'Team Leader', 'is_active' => true]);
        foreach (['competition', 'concert'] as $type) {
            $event = SchedulingEvent::create(['name' => 'Leader '.$type, 'event_type' => $type, 'event_date' => today()->addMonth()]);
            $shift = $event->shifts()->create(['shift_date' => $event->event_date, 'period' => $type === 'competition' ? 'morning' : null]);
            $profiles = collect();
            foreach (range(0, 2) as $i) {
                $role = CrewRole::factory()->create();
                $profile = CrewProfile::factory()->create();
                $profile->roles()->attach($role->id, ['status' => 'approved']);
                if ($i < 2) {
                    $profile->roles()->attach($leaderRole->id, ['status' => 'approved']);
                }
                $event->roleRequirements()->create(['crew_role_id' => $role->id]);
                $shift->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => 'draft']);
                $profiles->push($profile);
            }
            $url = fn ($profile) => route('admin.scheduling-shifts.crew.team-leader', [$shift, $profile]);
            $checkbox = fn ($profile) => 'class="team-leader-checkbox" type="checkbox" data-url="'.$url($profile).'"';
            $this->actingAs($staff)->get(route('admin.scheduling-events.index'))
                ->assertOk()->assertSee($checkbox($profiles[0]), false)->assertSee($checkbox($profiles[1]), false)->assertDontSee($checkbox($profiles[2]), false);
            $this->putJson($url($profiles[2]), ['is_team_leader' => true])->assertUnprocessable();
            $this->putJson($url($profiles[0]), ['is_team_leader' => true])->assertOk();
            $this->get(route('admin.scheduling-events.index'))->assertOk()
                ->assertSee($checkbox($profiles[0]), false)->assertDontSee($checkbox($profiles[1]), false);
            $this->putJson($url($profiles[1]), ['is_team_leader' => true])->assertUnprocessable();
            $this->assertSame(1, $shift->assignments()->where('is_team_leader', true)->count());
            $this->putJson($url($profiles[1]), ['is_team_leader' => false])->assertOk();
            $this->assertTrue($shift->assignments()->where('crew_profile_id', $profiles[0]->id)->first()->is_team_leader);
            $this->putJson($url($profiles[0]), ['is_team_leader' => false])->assertOk();
            $this->get(route('admin.scheduling-events.index'))->assertOk()
                ->assertSee($checkbox($profiles[0]), false)->assertSee($checkbox($profiles[1]), false);
            $this->putJson($url($profiles[1]), ['is_team_leader' => true])->assertOk();
        }
    }

    public function test_training_inactive_expired_and_future_qualifications_cannot_lead(): void
    {
        $role = CrewRole::firstOrCreate(['code' => 'team-leader'], ['name' => 'Team Leader', 'is_active' => true]);
        foreach ([['status' => 'training'], ['status' => 'inactive'], ['status' => 'approved', 'effective_until' => today()->subDay()], ['status' => 'approved', 'effective_from' => today()->addDay()]] as $qualification) {
            $profile = CrewProfile::factory()->create();
            $profile->roles()->attach($role->id, $qualification);
            $this->assertFalse($profile->canLeadShift(today()));
        }
        $profile = CrewProfile::factory()->create();
        $profile->roles()->attach($role->id, ['status' => 'approved', 'effective_from' => today(), 'effective_until' => today()]);
        $this->assertTrue($profile->canLeadShift(today()));
    }
}
