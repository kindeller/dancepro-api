<?php

namespace Tests\Feature\Tracking;

use App\Features\CompetitionContacts\Models\CompetitionContact;
use App\Features\Crew\Models\CrewRole;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Services\CompetitionTracker;
use App\Features\Tracking\Services\CompetitionTrackerBar;
use App\Features\Venues\Models\Venue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompetitionTrackerBarTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_task_opens_its_own_bar_without_creating_metadata_on_read(): void
    {
        [$admin, $event] = $this->fixture();
        $context = ['view' => 'organiser', 'year' => 2026, 'phase' => 'editing', 'attention' => true];
        $this->actingAs($admin)->withSession(['competition_tracker_context' => $context]);
        foreach (['event_details', 'programme', 'crew', 'photos', 'videos', 'follow_ups', 'finance'] as $key) {
            $url = route('admin.competition-tracker.tasks.show', [$event, $key]);
            if (in_array($key, ['crew', 'follow_ups'], true)) {
                $response = $this->get($url)->assertOk();
            } else {
                $destination = app(CompetitionTrackerBar::class)->sourceUrl($event, $key);
                $this->get($url)->assertRedirect($destination);
                $response = $this->get($destination)->assertOk();
            }
            $response->assertSee('Tracker task controls')->assertSee('Task instructions')
                ->assertSee('aria-label="Competition tasks"', false)
                ->assertSee(route('admin.concert-tracker.index', ['kind' => 'competition'] + $context))
                ->assertSee(route('admin.competition-tracker.tasks.update', [$event, $key]))
                ->assertDontSee('name="status_override"', false);
        }
        $this->assertDatabaseCount('concert_tracker_tasks', 0);
    }

    public function test_due_assignment_and_notes_are_task_scoped_and_audited(): void
    {
        [$admin, $event] = $this->fixture();
        $url = route('admin.competition-tracker.tasks.update', [$event, 'videos']);
        $this->actingAs($admin)->patchJson($url, ['panel' => 'due', 'due_date_override' => '2026-11-15'])
            ->assertOk()->assertJsonPath('success', true)->assertSee('15 Nov 2026');
        $this->patchJson($url, ['panel' => 'assignment', 'assignee_user_id' => $admin->id])->assertOk()->assertSee($admin->name);
        $this->patchJson($url, ['panel' => 'follow_up', 'follow_up_status' => 'waiting', 'follow_up_date' => '2026-11-16', 'note' => '<script>Check the export</script>'])
            ->assertOk()->assertSee('Check the export');
        $task = ConcertTrackerTask::where('scope_type', 'competition')->firstOrFail();
        $this->assertSame('videos', $task->task_key);
        $this->assertSame($admin->id, $task->assignee_user_id);
        $this->assertNull($task->status_override);
        $this->assertNull($task->completed_at);
        $this->assertCount(1, $task->notes);
        $this->assertSame($admin->id, $task->notes->first()->user_id);
        $this->assertDatabaseCount('concert_tracker_task_changes', 3);
        $this->assertSame(0, ConcertTrackerTask::where('scope_type', 'event')->count());
        $detail = app(CompetitionTracker::class)->detail($event, 'videos');
        $this->assertSame('2026-11-15', $detail['status']['dueDate']->toDateString());
        $this->assertSame('waiting', $detail['status']['key']);
        $this->assertTrue($detail['status']['attention']);
        $this->assertSame(1, $detail['status']['note_count']);
        $this->assertSame(1, $detail['administrativeFollowUps']->count());
        $this->get(route('admin.competition-tracker.tasks.show', [$event, 'follow_ups']))->assertOk()
            ->assertSee('3.2 Videos')->assertSee('&lt;script&gt;Check the export&lt;/script&gt;', false);
        $this->patchJson($url, ['panel' => 'follow_up', 'follow_up_status' => 'resolved', 'follow_up_date' => null])->assertOk();
        $this->assertCount(0, app(CompetitionTracker::class)->detail($event, 'follow_ups')['administrativeFollowUps']);
        $this->assertSame('complete', app(CompetitionTracker::class)->detail($event, 'follow_ups')['status']['key']);
        $followUpsUrl = route('admin.competition-tracker.tasks.update', [$event, 'follow_ups']);
        $this->patchJson($followUpsUrl, ['panel' => 'follow_up', 'follow_up_status' => 'open', 'follow_up_date' => null, 'note' => 'Check the delivery'])
            ->assertOk()->assertJsonPath('data.redirect', route('admin.competition-tracker.tasks.show', [$event, 'follow_ups']));
        $this->assertSame('failed', app(CompetitionTracker::class)->detail($event, 'follow_ups')['status']['key']);
        $this->patchJson($followUpsUrl, ['panel' => 'follow_up', 'follow_up_status' => 'resolved', 'follow_up_date' => null])->assertOk();
        $this->assertSame('complete', app(CompetitionTracker::class)->detail($event, 'follow_ups')['status']['key']);
        $this->patchJson($url, ['panel' => 'assignment', 'assignee_user_id' => null])->assertOk();
        $this->patchJson($url, ['panel' => 'due', 'due_date_override' => null])->assertOk();
        $this->assertNull(app(CompetitionTracker::class)->detail($event, 'videos')['status']['dueDate']);
        $this->assertNull($task->fresh()->assignee_user_id);
    }

    public function test_automatic_status_and_access_cannot_be_overridden(): void
    {
        [$admin, $event] = $this->fixture();
        $url = route('admin.competition-tracker.tasks.update', [$event, 'programme']);
        $this->actingAs($admin)->patchJson($url, ['panel' => 'status', 'status_override' => 'complete'])->assertUnprocessable();
        $this->patchJson($url, ['panel' => 'due', 'due_date_override' => null, 'status' => 'complete'])->assertUnprocessable();
        $customer = User::factory()->customer()->create();
        $this->patchJson($url, ['panel' => 'assignment', 'assignee_user_id' => $customer->id])->assertUnprocessable();
        $inactive = User::factory()->staff()->create(['is_active' => false]);
        $this->patchJson($url, ['panel' => 'assignment', 'assignee_user_id' => $inactive->id])->assertUnprocessable();
        $this->actingAs($customer)->get(route('admin.competition-tracker.tasks.show', [$event, 'crew']))->assertForbidden();
        $this->patchJson($url, ['panel' => 'due', 'due_date_override' => null])->assertForbidden();
        $this->actingAs($admin)->get(route('admin.competition-tracker.tasks.show', [$event, 'unknown']))->assertNotFound();
        $concert = SchedulingEvent::create(['name' => 'Concert', 'event_type' => 'concert', 'event_date' => '2026-11-06']);
        $this->get(route('admin.competition-tracker.tasks.show', [$concert, 'programme']))->assertNotFound();
        $event->update(['cancelled_at' => now()]);
        $this->get(route('admin.competition-tracker.tasks.show', [$event, 'crew']))->assertNotFound();
        $this->patchJson($url, ['panel' => 'due', 'due_date_override' => null])->assertNotFound();
        $this->assertDatabaseCount('concert_tracker_tasks', 0);
    }

    public function test_unprepared_video_task_has_a_useful_page_and_finance_does_not_certify_completion(): void
    {
        $admin = User::factory()->admin()->create();
        $event = SchedulingEvent::create(['name' => 'Unprepared competition', 'event_type' => 'competition', 'event_date' => '2026-11-06']);
        $this->actingAs($admin)->get(route('admin.competition-tracker.tasks.show', [$event, 'videos']))
            ->assertOk()->assertSee('Prepare the programme first')->assertSee('3.2 Videos');
        $this->patchJson(route('admin.competition-tracker.tasks.update', [$event, 'finance']),
            ['panel' => 'follow_up', 'follow_up_status' => 'open', 'follow_up_date' => null, 'note' => 'Confirm accommodation cost'])->assertOk();
        $this->assertTrue(app(CompetitionTracker::class)->detail($event, 'finance')['status']['informational']);
        $this->assertSame('in_progress', app(CompetitionTracker::class)->detail($event, 'finance')['status']['key']);
        $this->assertCount(0, app(CompetitionTracker::class)->detail($event, 'follow_ups')['administrativeFollowUps']);
        $photoRole = CrewRole::where('code', 'competition-photographer-p1')->firstOrFail();
        $event->roleRequirements()->create(['crew_role_id' => $photoRole->id, 'quantity' => 1]);
        $this->get(route('admin.competition-tracker.tasks.show', [$event, 'videos']))
            ->assertOk()->assertSee('Competition videos are not required')->assertSee('Open event details')
            ->assertDontSee('Prepare the programme first')->assertDontSee('Open programme preparation');
    }

    public function test_deadline_override_clears_only_the_date_warning_and_restores_the_standard_deadline(): void
    {
        [$admin, $event] = $this->fixture();
        $this->travelTo(now()->setDate(2026, 11, 10));
        $this->assertTrue(app(CompetitionTracker::class)->detail($event, 'crew')['status']['overdue']);
        $url = route('admin.competition-tracker.tasks.update', [$event, 'crew']);
        Cache::put('competition-tracker-attention:2026', 999);
        $this->actingAs($admin)->patchJson($url, ['panel' => 'due', 'due_date_override' => '2026-11-15'])->assertOk();
        $this->assertNull(Cache::get('competition-tracker-attention:2026'));
        $status = app(CompetitionTracker::class)->detail($event, 'crew')['status'];
        $this->assertFalse($status['overdue']);
        $this->assertFalse($status['attention']);
        $this->assertSame('2 unfilled', $status['label']);
        $this->patchJson($url, ['panel' => 'due', 'due_date_override' => null])->assertOk();
        $status = app(CompetitionTracker::class)->detail($event, 'crew')['status'];
        $this->assertSame('2026-11-06', $status['dueDate']->toDateString());
        $this->assertTrue($status['overdue']);
    }

    private function fixture(): array
    {
        Cache::flush();
        $admin = User::factory()->admin()->create();
        $contact = CompetitionContact::create(['name' => 'Tracker competition', 'code' => 'BAR', 'organiser_name' => 'Example organiser', 'organiser_email' => 'example@example.test', 'organiser_phone' => '0400000000']);
        $event = SchedulingEvent::create(['name' => 'Competition bar test', 'event_type' => 'competition', 'event_date' => '2026-11-06',
            'venue_id' => Venue::create(['name' => 'Example Theatre'])->id, 'competition_contact_id' => $contact->id]);
        $event->shifts()->create(['shift_date' => '2026-11-06', 'period' => 'morning']);
        foreach (['competition-photographer-p1', 'competition-videographer'] as $code) {
            $event->roleRequirements()->create(['crew_role_id' => CrewRole::where('code', $code)->firstOrFail()->id, 'quantity' => 1]);
        }
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $day = (string) Str::uuid();
        $section = (string) Str::uuid();
        $nodes = [
            ['uuid' => $day, 'kind' => 'day', 'title' => 'Friday', 'date' => '2026-11-06'],
            ['uuid' => $section, 'parent_uuid' => $day, 'kind' => 'section', 'title' => 'Jazz', 'number' => '1'],
            ['uuid' => (string) Str::uuid(), 'parent_uuid' => $section, 'kind' => 'item', 'title' => 'Example dancer', 'number' => '1'],
        ];
        $snapshot = ['event_type' => 'competition', 'nodes' => $nodes];
        $revision = $programme->revisions()->create(['version' => 1, 'confirmed_at' => now(), 'snapshot' => $snapshot]);
        $plan = ProgrammeUploadPlan::create(['programme_id' => $programme->id, 'programme_revision_id' => $revision->id, 'digest' => hash('sha256', json_encode($nodes)), 'snapshot' => $snapshot]);
        ProgrammePhotoGallery::create(['scheduling_event_id' => $event->id, 'programme_upload_plan_id' => $plan->id]);

        return [$admin, $event];
    }
}
