<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Models\CrewNotification;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaveAllShiftTimesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_shift_times_save_together_and_notify_each_assignment_once(): void
    {
        $event = $this->event();
        $shifts = $event->shifts;
        $role = CrewRole::factory()->create();
        foreach ($shifts->take(2) as $shift) {
            $shift->assignments()->create(['crew_role_id' => $role->id, 'crew_profile_id' => CrewProfile::factory()->create()->id, 'status' => 'published', 'acknowledgement_status' => 'acknowledged']);
        }
        $rows = [['uuid' => $shifts[0]->uuid, 'start_time' => '09:00', 'finish_time' => '12:00'], ['uuid' => $shifts[1]->uuid, 'start_time' => '13:00', 'finish_time' => '17:00'], ['uuid' => $shifts[2]->uuid, 'start_time' => '', 'finish_time' => '']];
        $url = route('admin.scheduling-events.times', $event);
        $this->actingAs(User::factory()->staff()->create())->from(route('admin.scheduling-events.show', $event))->patch($url, ['shifts' => $rows])->assertRedirect(route('admin.scheduling-events.show', $event))->assertSessionHas('status', 'Schedule times updated.');
        $this->assertSame('09:00', $shifts[0]->fresh()->starts_at->format('H:i'));
        $this->assertSame('07:30', $shifts[0]->fresh()->posted_arrival_at->format('H:i'));
        $this->assertSame('17:20', $shifts[1]->fresh()->estimated_finish_at->format('H:i'));
        $this->assertNull($shifts[2]->fresh()->starts_at);
        $this->assertSame(2, CrewNotification::where('type', 'shift_changed')->count());
        foreach ($shifts->take(2) as $shift) {
            $assignment = $shift->assignments()->first();
            $this->assertSame('reset_by_material_change', $assignment->acknowledgement_status);
            $this->assertSame('TBC', $assignment->acknowledgement_changes['start']['before']);
            $this->assertSame($shift->fresh()->starts_at->format('g:i a'), $assignment->acknowledgement_changes['start']['after']);
        }
        $customArrival = $shifts[0]->shift_date->toDateString().' 08:00:00';
        $shifts[0]->update(['posted_arrival_at' => $customArrival]);
        $this->patch($url, ['shifts' => $rows])->assertRedirect();
        $this->assertSame($customArrival, $shifts[0]->fresh()->posted_arrival_at->toDateTimeString());
        $this->assertSame(2, CrewNotification::where('type', 'shift_changed')->count());
        $this->get(route('admin.scheduling-events.show', $event))->assertOk()->assertSee('Save all times')->assertSee('form="event-schedule-times"', false);
    }

    public function test_invalid_or_incomplete_row_prevents_any_times_from_saving(): void
    {
        $event = $this->event();
        $shifts = $event->shifts;
        $this->actingAs(User::factory()->staff()->create());
        foreach ([['start_time' => '14:00', 'finish_time' => '13:00'], ['start_time' => '14:00', 'finish_time' => ''], ['start_time' => '', 'finish_time' => '13:00']] as $invalid) {
            $rows = [['uuid' => $shifts[0]->uuid, 'start_time' => '09:00', 'finish_time' => '12:00'], ['uuid' => $shifts[1]->uuid] + $invalid];
            $this->patchJson(route('admin.scheduling-events.times', $event), ['shifts' => $rows])->assertUnprocessable();
            $this->assertNull($shifts[0]->fresh()->starts_at);
            $this->assertNull($shifts[1]->fresh()->starts_at);
        }
    }

    public function test_existing_overnight_times_can_be_left_unchanged_while_other_shifts_are_edited(): void
    {
        $event = $this->event();
        $shifts = $event->shifts;
        $date = $shifts[0]->shift_date;
        $finish = $date->copy()->addDay()->format('Y-m-d').' 01:00:00';
        $shifts[0]->update(['starts_at' => $date->format('Y-m-d').' 20:00:00', 'estimated_finish_at' => $finish, 'posted_arrival_at' => $date->format('Y-m-d').' 19:00:00']);
        $this->actingAs(User::factory()->staff()->create())->patchJson(route('admin.scheduling-events.times', $event), ['shifts' => [
            ['uuid' => $shifts[0]->uuid, 'start_time' => '20:00', 'finish_time' => '01:00'],
            ['uuid' => $shifts[1]->uuid, 'start_time' => '13:00', 'finish_time' => '17:00'],
        ]])->assertRedirect();
        $this->assertSame($finish, $shifts[0]->fresh()->estimated_finish_at->toDateTimeString());
        $this->assertSame('19:00', $shifts[0]->fresh()->posted_arrival_at->format('H:i'));
        $this->assertSame('13:00', $shifts[1]->fresh()->starts_at->format('H:i'));
    }

    public function test_other_event_shifts_and_unauthorised_users_cannot_save(): void
    {
        $event = $this->event();
        $other = $this->event();
        $row = ['uuid' => $other->shifts->first()->uuid, 'start_time' => '09:00', 'finish_time' => '12:00'];
        $this->actingAs(User::factory()->crew()->create())->patchJson(route('admin.scheduling-events.times', $event), ['shifts' => [$row]])->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->patchJson(route('admin.scheduling-events.times', $event), ['shifts' => [$row]])->assertUnprocessable();
        $this->assertNull($other->shifts->first()->fresh()->starts_at);
        $this->patchJson(route('admin.scheduling-events.times', $event), ['shifts' => [['uuid' => $event->shifts->first()->uuid, 'start_time' => '', 'finish_time' => '']]])->assertUnprocessable();
    }

    private function event(): SchedulingEvent
    {
        $event = SchedulingEvent::create(['name' => 'Bulk schedule', 'event_type' => 'competition', 'event_date' => today()->addMonth(), 'roster_status' => 'published']);
        $event->shifts()->create(['shift_date' => $event->event_date, 'period' => 'morning', 'requires_setup' => true]);
        $event->shifts()->create(['shift_date' => $event->event_date, 'period' => 'afternoon', 'requires_set_down' => true]);
        $event->shifts()->create(['shift_date' => $event->event_date->copy()->addDay(), 'period' => 'morning']);

        return $event;
    }
}
