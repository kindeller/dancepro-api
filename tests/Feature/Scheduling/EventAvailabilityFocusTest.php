<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Models\EventTypeDefinition;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventAvailabilityFocusTest extends TestCase
{
    use RefreshDatabase;

    public function test_focus_selects_one_or_multiple_competitions_and_actual_shift_day(): void
    {
        $first = $this->competition('First comp');
        $second = $this->competition('Second comp');
        $third = $this->competition('Unselected comp');
        $later = $first->shifts()->create(['shift_date' => '2026-11-07', 'period' => 'morning']);
        $this->actingAs(User::factory()->staff()->create());
        $response = $this->get(route('admin.scheduling-events.index', ['focus' => 'competitions', 'events' => [$first->uuid, $second->uuid], 'day' => '2026-11-06']))->assertOk();
        $this->assertSame([$first->id, $second->id], $response->viewData('rows')->pluck('item.scheduling_event_id')->all());
        $response->assertSee('2 results')->assertSee('Remove First comp')->assertSee('More filters');
        $single = $this->get(route('admin.scheduling-events.index', ['focus' => 'competitions', 'events' => [$first->uuid], 'day' => '2026-11-07']))->assertOk();
        $this->assertSame([$later->id], $single->viewData('rows')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->get(route('admin.scheduling-events.index', ['focus' => 'competitions']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 4);
        $this->get(route('admin.scheduling-events.index', ['focus' => 'all', 'events' => [$third->uuid]]))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 4);
    }

    public function test_studio_focus_retains_legacy_search_status_and_type_filters(): void
    {
        $studio = Studio::factory()->create();
        $other = Studio::factory()->create();
        $type = EventTypeDefinition::firstOrCreate(['code' => 'focus-concert'], ['name' => 'Focus concert', 'system_category' => 'concert', 'is_active' => true]);
        foreach ([[$studio, 'Junior concert', 'open'], [$studio, 'Senior concert', 'closed'], [$other, 'Junior concert', 'open']] as [$owner, $name, $status]) {
            $event = SchedulingEvent::create(['studio_id' => $owner->id, 'name' => $name, 'event_type' => 'concert', 'event_type_definition_id' => $type->id, 'event_date' => '2026-11-06', 'availability_status' => $status]);
            $event->shifts()->create(['shift_date' => '2026-11-06']);
        }
        $this->competition('Competition without studio');
        $this->actingAs(User::factory()->staff()->create());
        $query = ['studio' => $studio->uuid, 'search' => 'Junior', 'status' => 'open', 'type' => $type->uuid];
        $response = $this->get(route('admin.scheduling-events.index', $query))->assertOk();
        $this->assertSame(1, $response->viewData('rows')->total());
        $this->assertSame('studio', $response->viewData('filters')['focus']);
        $response->assertSee('Remove '.$studio->name)->assertSee('Status: Open');
        $this->get(route('admin.scheduling-events.index', ['focus' => 'studio']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 3);
        $this->get(route('admin.scheduling-events.index', ['focus' => 'all', 'studio' => $studio->uuid]))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 4);
    }

    public function test_focused_view_keeps_warning_context_outside_selected_events(): void
    {
        $profile = CrewProfile::factory()->create();
        $role = CrewRole::factory()->create();
        $first = $this->competition('Friday comp', 'afternoon');
        $second = $this->competition('Saturday comp');
        $second->shifts()->update(['shift_date' => '2026-11-07']);
        foreach ([$first, $second] as $event) {
            $event->roleRequirements()->create(['crew_role_id' => $role->id]);
            $event->shifts->first()->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => $role->id, 'status' => 'draft']);
        }
        $response = $this->actingAs(User::factory()->staff()->create())->get(route('admin.scheduling-events.index', ['focus' => 'competitions', 'events' => [$first->uuid], 'day' => '2026-11-06']))->assertOk();
        $this->assertSame(1, $response->viewData('rows')->total());
        $response->assertSee('assignment-cell assignment-caution', false);
    }

    public function test_invalid_focus_event_and_dates_are_rejected(): void
    {
        $concert = SchedulingEvent::create(['name' => 'Not a competition', 'event_type' => 'concert', 'event_date' => '2026-11-06']);
        $this->actingAs(User::factory()->staff()->create());
        foreach ([['focus' => 'invalid'], ['day' => '2026-02-30'], ['events' => [$concert->uuid]], ['events' => ['invalid']]] as $query) {
            $this->getJson(route('admin.scheduling-events.index', $query))->assertUnprocessable();
        }
    }

    private function competition(string $name, string $period = 'morning'): SchedulingEvent
    {
        $event = SchedulingEvent::create(['name' => $name, 'event_type' => 'competition', 'event_date' => '2026-11-06']);
        $event->shifts()->create(['shift_date' => '2026-11-06', 'period' => $period]);

        return $event;
    }
}
