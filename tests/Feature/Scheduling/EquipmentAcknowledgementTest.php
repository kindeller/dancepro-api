<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Models\CrewNotification;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Models\SchedulingShiftAssignment;
use App\Features\Scheduling\Support\AssignmentEquipmentItems;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentAcknowledgementTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_changes_and_removals_preserve_acknowledgement_without_resending(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $assignment = $this->assignment();
        $acknowledged = $assignment->acknowledged_at->toDateTimeString();
        $notified = $assignment->notified_at->toDateTimeString();
        foreach (AssignmentEquipmentItems::MEDIA_CODES as $code) {
            foreach ([[true, false, null], [false, true, 'Collect at the end'], [false, false, null]] as [$bring, $take, $notes]) {
                $this->putJson(route('admin.scheduling-assignments.equipment', $assignment), ['item_code' => $code, 'is_bringing' => $bring, 'is_taking' => $take, 'other_notes' => $notes])->assertOk();
                $assignment->refresh();
                $this->assertSame('acknowledged', $assignment->acknowledgement_status);
                $this->assertSame($acknowledged, $assignment->acknowledged_at->toDateTimeString());
                $this->assertSame($notified, $assignment->notified_at->toDateTimeString());
                $this->assertSame('published', $assignment->shift->schedulingEvent->roster_status);
                if ($bring || $take) {
                    $this->assertDatabaseHas('assignment_equipment_responsibilities', ['scheduling_shift_assignment_id' => $assignment->id, 'item_code' => $code, 'is_bringing' => $bring, 'is_taking' => $take, 'other_notes' => $notes]);
                } else {
                    $this->assertDatabaseMissing('assignment_equipment_responsibilities', ['scheduling_shift_assignment_id' => $assignment->id, 'item_code' => $code]);
                }
            }
        }
        $this->assertSame(0, CrewNotification::where('type', 'shift_changed')->count());
    }

    public function test_large_equipment_changes_still_require_acknowledgement(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $largeCodes = array_diff(array_keys(AssignmentEquipmentItems::all()), AssignmentEquipmentItems::MEDIA_CODES);
        foreach ($largeCodes as $code) {
            $assignment = $this->assignment();
            $this->putJson(route('admin.scheduling-assignments.equipment', $assignment), ['item_code' => $code, 'is_bringing' => true, 'is_taking' => false])->assertOk();
            $assignment->refresh();
            $this->assertSame('reset_by_material_change', $assignment->acknowledgement_status);
            $this->assertNull($assignment->acknowledged_at);
            $this->assertSame('changed', $assignment->shift->schedulingEvent->roster_status);
            $this->assertSame(1, CrewNotification::where('destination_id', $assignment->uuid)->where('type', 'shift_changed')->count());
            $assignment->update(['acknowledgement_status' => 'acknowledged', 'acknowledged_at' => now()]);
            $assignment->shift->schedulingEvent->update(['roster_status' => 'published']);
            $this->putJson(route('admin.scheduling-assignments.equipment', $assignment), ['item_code' => $code, 'is_bringing' => false, 'is_taking' => false])->assertOk();
            $this->assertSame('reset_by_material_change', $assignment->fresh()->acknowledgement_status);
            $this->assertSame(2, CrewNotification::where('destination_id', $assignment->uuid)->where('type', 'shift_changed')->count());
        }
    }

    public function test_unchanged_equipment_saves_do_not_reset_acknowledgement(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $assignment = $this->assignment();
        $assignment->equipmentResponsibilities()->create(['item_code' => 'video_1', 'is_bringing' => true, 'is_taking' => false]);
        $this->putJson(route('admin.scheduling-assignments.equipment', $assignment), ['item_code' => 'video_1', 'is_bringing' => true, 'is_taking' => false])->assertOk();
        $this->assertSame('acknowledged', $assignment->fresh()->acknowledgement_status);
        $this->assertSame(0, CrewNotification::where('type', 'shift_changed')->count());
        $this->putJson(route('admin.scheduling-assignments.equipment', $assignment), ['item_code' => 'backdrop_1', 'is_bringing' => false, 'is_taking' => false])->assertOk();
        $this->assertSame('acknowledged', $assignment->fresh()->acknowledgement_status);
    }

    private function assignment(): SchedulingShiftAssignment
    {
        $profile = CrewProfile::factory()->create();
        $event = SchedulingEvent::create(['name' => 'Acknowledged event', 'event_type' => 'concert', 'event_date' => today()->addMonth(), 'roster_status' => 'published']);
        $shift = $event->shifts()->create(['shift_date' => $event->event_date]);

        return $shift->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => CrewRole::factory()->create()->id, 'status' => 'published', 'acknowledgement_status' => 'acknowledged', 'acknowledged_at' => now()->subDay(), 'notified_at' => now()->subDays(2)]);
    }
}
