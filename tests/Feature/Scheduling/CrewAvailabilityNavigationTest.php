<?php

namespace Tests\Feature\Scheduling;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Scheduling\Services\CrewMobileAvailability;
use App\Features\Scheduling\Services\EventAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrewAvailabilityNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_competition_shifts_are_chronological_in_crew_and_admin_views(): void
    {
        $user = User::factory()->crew()->create();
        $profile = CrewProfile::factory()->for($user)->create();
        $date = today()->addMonth();
        $event = SchedulingEvent::create(['name' => 'Chronological competition', 'event_type' => 'competition', 'event_date' => $date, 'availability_status' => 'open', 'availability_deadline' => now()->addWeek()]);
        // Deliberately create the later day and afternoon first, with times TBC.
        $later = $event->shifts()->create(['shift_date' => $date->copy()->addDay(), 'period' => 'morning']);
        $afternoon = $event->shifts()->create(['shift_date' => $date, 'period' => 'afternoon']);
        $morning = $event->shifts()->create(['shift_date' => $date, 'period' => 'morning']);
        $expected = [$morning->id, $afternoon->id, $later->id];
        $this->assertSame($expected, $event->fresh()->shifts->modelKeys());
        $this->assertSame($date->format('D j M Y').' – '.$date->copy()->addDay()->format('D j M Y'), $event->fresh()->displayDateRange());

        foreach (['detailed', 'grid'] as $layout) {
            $this->actingAs($user)->get(route('crew.availability.index', ['view' => 'availability', 'layout' => $layout]))
                ->assertOk()->assertViewHas('events', fn ($events) => $events->first()->shifts->modelKeys() === $expected);
        }
        $mobile = app(CrewMobileAvailability::class)->for($profile);
        $this->assertSame([$morning->uuid, $afternoon->uuid, $later->uuid], $mobile->pluck('shift_id')->all());
        $rows = app(EventAvailability::class)->page([], $event)['rows'];
        $this->assertSame($expected, $rows->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->actingAs(User::factory()->staff()->create())->get(route('admin.scheduling-events.show', $event))
            ->assertOk()->assertSee($event->fresh()->displayDateRange())->assertSeeInOrder(['· Morning', '· Afternoon']);
        $this->get(route('admin.scheduling-events.edit', $event))->assertOk()->assertSee('day-weekday', false);

        $single = SchedulingEvent::create(['name' => 'Single date', 'event_type' => 'competition', 'event_date' => $date]);
        $this->assertSame($date->format('D j M Y'), $single->displayDateRange());
        $this->assertSame(['start' => $date->toDateString(), 'end' => $date->toDateString()], $single->dateRange());
        $this->assertSame(['start' => null, 'end' => null], (new SchedulingEvent)->dateRange());
        $this->assertSame('TBC', (new SchedulingEvent)->displayDateRange());
    }

    public function test_answering_last_request_keeps_availability_tab_instead_of_switching_to_acknowledge(): void
    {
        $user = User::factory()->crew()->create();
        $profile = CrewProfile::factory()->for($user)->create();
        $event = SchedulingEvent::create(['name' => 'Open availability', 'event_type' => 'concert', 'event_date' => today()->addMonth(), 'availability_status' => 'open', 'availability_deadline' => now()->addWeek()]);
        $shift = $event->shifts()->create(['shift_date' => $event->event_date]);
        $other = SchedulingEvent::create(['name' => 'Awaiting acknowledgement', 'event_type' => 'concert', 'event_date' => today()->addMonth(), 'availability_status' => 'closed']);
        $otherShift = $other->shifts()->create(['shift_date' => $other->event_date]);
        $otherShift->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => CrewRole::factory()->create()->id, 'status' => 'published', 'acknowledgement_status' => 'not_acknowledged']);

        $home = route('crew.availability.index');
        $this->actingAs($user)->get($home)->assertOk()->assertViewHas('filter', 'availability');
        $target = route('crew.availability.index', ['view' => 'availability', 'layout' => 'detailed']);
        $this->from($home)->put(route('crew.availability.store', $shift), ['status' => 'available', 'layout' => 'detailed'])->assertRedirect($target);
        $this->get($target)->assertOk()->assertViewHas('filter', 'availability')->assertViewHas('pendingAvailability', 0)->assertSee('Availability saved');
        $this->from($home)->delete(route('crew.availability.clear', $shift), ['layout' => 'detailed'])->assertRedirect($target);
        $this->get($target)->assertOk()->assertViewHas('filter', 'availability')->assertViewHas('pendingAvailability', 1);

        $grid = route('crew.availability.index', ['view' => 'availability', 'layout' => 'grid']);
        $this->from($grid)->put(route('crew.availability.store', $shift), ['status' => 'unavailable', 'layout' => 'grid'])->assertRedirect($grid);
        $this->from($grid)->delete(route('crew.availability.clear', $shift), ['layout' => 'grid'])->assertRedirect($grid);
        $this->putJson(route('crew.availability.store', $shift), ['status' => 'available', 'layout' => 'grid'])->assertOk()->assertJsonPath('status', 'available');
        $this->get($grid)->assertOk()->assertViewHas('filter', 'availability')->assertViewHas('availabilityLayout', 'grid');
    }
}
