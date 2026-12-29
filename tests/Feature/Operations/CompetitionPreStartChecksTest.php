<?php

namespace Tests\Feature\Operations;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Operations\Models\ChecklistTemplate;
use App\Features\Operations\Services\ChecklistItemsForAssignment;
use App\Features\Operations\Services\ChecklistProgressForAssignments;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompetitionPreStartChecksTest extends TestCase
{
    use RefreshDatabase;

    public static function shifts(): array
    {
        return [
            'later competition afternoon' => ['competition', 'afternoon', 0, false],
            'afternoon is first competition shift' => ['competition', 'afternoon', null, true],
            'morning on a different day' => ['competition', 'afternoon', -1, true],
            'competition morning' => ['competition', 'morning', null, true],
            'concert unaffected' => ['concert', 'afternoon', 0, true],
        ];
    }

    #[DataProvider('shifts')]
    public function test_checks_apply_only_to_the_first_competition_shift_of_the_day(string $type, string $period, ?int $morningDayOffset, bool $required): void
    {
        $user = User::factory()->crew()->create();
        $profile = CrewProfile::factory()->for($user)->create();
        $role = CrewRole::query()->firstOrCreate(['code' => 'competition-videographer'], ['name' => 'Competition Videographer', 'event_type' => 'competition', 'is_active' => true]);
        $date = today()->addWeek();
        $event = SchedulingEvent::query()->create(['name' => 'Pre-start event', 'event_type' => $type, 'event_date' => $date]);
        if ($morningDayOffset !== null) {
            // The earlier shift counts even if this crew member is not assigned to it.
            $event->shifts()->create(['period' => 'morning', 'shift_date' => $date->copy()->addDays($morningDayOffset)]);
        }
        $shift = $event->shifts()->create(['period' => $period, 'shift_date' => $date]);
        $assignment = $shift->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => 'published']);
        $template = ChecklistTemplate::query()->create(['name' => 'Pre-start template', 'event_type' => $type, 'is_active' => true]);
        $item = $template->items()->create(['instruction' => 'Test equipment before starting.', 'sort_order' => 1]);

        $upcoming = $this->actingAs($user)->get(route('crew.availability.index', ['view' => 'upcoming']))->assertOk();
        $details = $this->get(route('crew.assignments.show', $assignment))->assertOk();
        if ($required) {
            $upcoming->assertSee('Open Pre-start checks');
            $details->assertSee('Test equipment before starting.');
        } else {
            $upcoming->assertDontSee('Pre-start checks')->assertDontSee('<dialog class="prestart-dialog"', false);
            $details->assertDontSee('Your checklist')->assertDontSee('Test equipment before starting.');
        }
        $this->assertCount($required ? 1 : 0, app(ChecklistItemsForAssignment::class)->get($assignment));
        $progress = app(ChecklistProgressForAssignments::class)->execute(collect([$assignment]));
        $this->assertSame($required, $progress[$assignment->id]['required']);
        $this->assertSame($required ? 1 : 0, $progress[$assignment->id]['total']);
        $this->putJson(route('crew.assignments.checklist.toggle', [$assignment, $item]), ['completed' => true])->assertStatus($required ? 200 : 404);
        if (! $required) {
            $this->assertDatabaseMissing('assignment_checklist_completions', ['scheduling_shift_assignment_id' => $assignment->id]);
        }
    }
}
