<?php

namespace Tests\Feature\Tracking;

use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Media\Models\MediaAsset;
use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Services\TrackerWorkspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SharedTrackerWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigation_and_read_only_refresh_preserve_both_workflows(): void
    {
        [$admin, $event] = $this->fixture();
        $this->actingAs($admin)->get(route('admin.competition-tracker.tasks.show', [$event, 'crew']))->assertOk()
            ->assertSee('Why this status?')->assertSee('Task phases')->assertSee('Crew workspace')->assertSee('Next steps:');
        $this->getJson(route('admin.event-tracker.status', [$event, 'crew']))->assertOk()->assertJsonPath('success', true)->assertDontSee('name="status_override"', false);
        $this->assertDatabaseCount('concert_tracker_tasks', 0);
        $concert = SchedulingEvent::create(['name' => 'Concert workspace', 'availability_status' => 'open', 'event_type' => 'concert', 'event_date' => '2026-11-06']);
        $navigation = app(TrackerWorkspace::class)->navigation($concert, 'video_uploaded');
        $this->assertCount(4, $navigation['phaseLinks']);
        $this->assertCount(6, $navigation['taskLinks']);
        $this->assertSame('3.4 Video uploads', collect($navigation['taskLinks'])->firstWhere('current', true)['label']);
        $this->actingAs(User::factory()->customer()->create())->getJson(route('admin.event-tracker.status', [$event, 'crew']))->assertForbidden();
    }

    public function test_photo_progress_and_day_section_context_are_linked(): void
    {
        [$admin, $event, $programme, $plan] = $this->fixture();
        $this->actingAs($admin)->get(route('admin.competition-tracker.tasks.show', [$event, 'photos']))->assertRedirect(route('admin.photo-uploads.show', [$event, 'tracker_task' => 'photos']));
        $this->get(route('admin.photo-uploads.show', [$event, 'day' => $plan->snapshot['nodes'][0]['uuid'], 'section' => $plan->snapshot['nodes'][1]['uuid']]))
            ->assertOk()->assertSee('Photo workspace')->assertSee('Customer preview')->assertSee('Videos')->assertSee('Programme');
        $this->get(route('admin.programmes.show', $event))->assertOk()->assertSee('Programme versions')->assertSee('Current draft:')->assertSee('Uploader version:');
    }

    public function test_follow_up_resolution_is_audited_without_certifying_source_completion(): void
    {
        [$admin, $event] = $this->fixture();
        $task = ConcertTrackerTask::create(['scope_type' => 'competition', 'scope_id' => $event->id, 'task_key' => 'photos', 'follow_up_status' => 'open', 'assignee_user_id' => $admin->id]);
        $task->notes()->create(['user_id' => $admin->id, 'body' => 'Ask about missing photos.']);
        $this->actingAs($admin)->get(route('admin.event-tracker.follow-ups', $event))->assertOk()->assertSee('Ask about missing photos.')->assertSee($admin->name)->assertSee('Mark follow-up resolved');
        $this->patch(route('admin.event-tracker.follow-ups.resolve', [$event, 'photos']))->assertRedirect();
        $this->assertSame('resolved', $task->fresh()->follow_up_status);
        $this->assertNotSame('complete', $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);
        $this->assertDatabaseHas('concert_tracker_task_changes', ['concert_tracker_task_id' => $task->id, 'user_id' => $admin->id]);
        $this->patch(route('admin.event-tracker.follow-ups.resolve', [$event, 'photos']))->assertStatus(409);
        $this->patch(route('admin.event-tracker.follow-ups.resolve', [$event, 'finance']))->assertNotFound();
    }

    public function test_admin_completes_only_current_fully_verified_matched_competition_batches(): void
    {
        Queue::fake();
        [$admin, $event, $programme, $plan] = $this->fixture();
        [$batch, $file] = $this->batch($admin, $event, $plan);
        $url = route('admin.competition-videos.complete', [$event, $batch]);
        $this->actingAs($admin)->get(route('admin.competition-videos.index', $event))->assertOk()->assertDontSee('Complete verified batch');
        $this->post($url)->assertStatus(409);
        $file->update(['status' => 'verified', 'verified_at' => now()]);
        $this->get(route('admin.competition-videos.index', $event))->assertOk()->assertSee('Complete verified batch');
        $this->post($url)->assertRedirect()->assertSessionHas('status');
        $this->assertSame('complete', $batch->fresh()->status);
        $this->assertTrue(MediaAsset::where('original_filename', 'FLOW_01_01.mp4')->firstOrFail()->is_visible);
        $this->assertDatabaseHas('programme_upload_audits', ['actor_user_id' => $admin->id, 'action' => 'competition_video_batch_completed']);
        $this->post($url)->assertRedirect();
        $this->assertDatabaseCount('programme_upload_audits', 1);
        $this->actingAs(User::factory()->crew()->create())->post($url)->assertForbidden();
    }

    public function test_stale_foreign_unmatched_and_missing_verified_evidence_batches_cannot_publish(): void
    {
        [$admin, $event, $programme, $plan] = $this->fixture();
        [$batch, $file] = $this->batch($admin, $event, $plan);
        $this->actingAs($admin);
        $url = route('admin.competition-videos.complete', [$event, $batch]);
        $file->update(['status' => 'verified', 'item_uuid' => null, 'verified_at' => now()]);
        $this->post($url)->assertStatus(409);
        $file->update(['item_uuid' => $plan->snapshot['nodes'][2]['uuid'], 'verified_at' => null]);
        $this->post($url)->assertStatus(409);
        $file->update(['verified_at' => now()]);
        $programme->revisions()->create(['version' => 2, 'confirmed_at' => now(), 'snapshot' => $plan->snapshot]);
        $this->post($url)->assertStatus(409);
        $foreign = SchedulingEvent::create(['name' => 'Other', 'event_type' => 'competition', 'event_date' => '2026-11-06']);
        $this->post(route('admin.competition-videos.complete', [$foreign, $batch]))->assertNotFound();
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_video_filters_are_scoped_and_completed_batches_are_collapsed(): void
    {
        [$admin, $event, , $plan] = $this->fixture();
        $this->actingAs($admin)->get(route('admin.competition-videos.index', [$event, 'state' => 'available']))->assertOk()->assertSee('No routines match these filters.');
        $this->get(route('admin.competition-videos.index', [$event, 'state' => 'attention', 'section' => $plan->snapshot['nodes'][1]['uuid']]))->assertOk()->assertSee('Test dancer')->assertSee('Hold video');
        $this->getJson(route('admin.competition-videos.index', [$event, 'state' => 'invalid']))->assertUnprocessable();
    }

    public function test_next_actions_prioritise_due_work_and_keep_finance_and_future_emails_out(): void
    {
        $tasks = collect([
            'programme' => ['key' => 'waiting', 'detailUrl' => '/programme', 'detail' => 'Confirm', 'label' => 'Waiting'],
            'invoice_sent' => ['key' => 'waiting', 'detailUrl' => '/invoice', 'detail' => 'Unpaid', 'label' => 'Not paid', 'overdue' => true],
            'finance' => ['key' => 'in_progress', 'detailUrl' => '/revenue', 'detail' => '', 'label' => 'Finance', 'informational' => true],
            'concert_week_email' => ['key' => 'waiting', 'detailUrl' => '/email', 'detail' => '', 'label' => 'Email', 'dueDate' => today()->addWeek()],
        ]);
        $actions = app(TrackerWorkspace::class)->nextActions($tasks);
        $this->assertCount(2, $actions);
        $this->assertSame('/invoice', $actions[0]['url']);
    }

    public function test_crew_tabs_show_times_and_named_published_acknowledgements(): void
    {
        [$admin, $event] = $this->fixture();
        $profile = CrewProfile::factory()->for(User::factory()->crew()->create(['name' => 'Alex Workspace']))->create(['preferred_name' => 'Alex Workspace']);
        $assignment = $event->shifts->first()->assignments()->create(['crew_profile_id' => $profile->id, 'crew_role_id' => CrewRole::where('code', 'competition-videographer')->value('id'), 'status' => 'published', 'acknowledgement_status' => 'not_acknowledged']);
        $url = route('admin.competition-tracker.tasks.show', [$event, 'crew']);
        $this->actingAs($admin)->get($url.'?crew_tab=schedule')->assertOk()->assertSee('Save all times')->assertSee('Start time')->assertDontSee('Pre-start progress');
        $this->get($url.'?crew_tab=acknowledgements')->assertOk()->assertSee('Alex Workspace')->assertSee('Morning');
        $assignment->update(['acknowledgement_status' => 'acknowledged', 'acknowledged_at' => now()]);
        $this->get($url.'?crew_tab=acknowledgements')->assertOk()->assertSee('No published shifts are waiting for acknowledgement.');
    }

    public function test_concert_follow_ups_resolve_notes_without_completing_the_edit(): void
    {
        $admin = User::factory()->admin()->create();
        $event = SchedulingEvent::create(['name' => 'Concert follow-up', 'event_type' => 'concert', 'event_date' => '2026-11-06', 'availability_status' => 'open']);
        $task = ConcertTrackerTask::create(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'concert_edited', 'status' => 'in_progress', 'follow_up_status' => 'waiting', 'assignee_user_id' => $admin->id]);
        $task->notes()->create(['user_id' => $admin->id, 'body' => 'Confirm replacement export.']);
        $this->actingAs($admin)->get(route('admin.event-tracker.follow-ups', $event))->assertOk()->assertSee('Confirm replacement export.');
        $this->patch(route('admin.event-tracker.follow-ups.resolve', [$event, 'concert_edited']))->assertRedirect();
        $this->assertSame('resolved', $task->fresh()->follow_up_status);
        $this->assertSame('in_progress', $task->fresh()->status);
        $this->assertNull($task->fresh()->completed_at);
        $this->getJson(route('admin.event-tracker.status', [$event, 'concert_edited']))->assertOk()->assertSee('Updated by the editor');
    }

    private function batch(User $admin, SchedulingEvent $event, ProgrammeUploadPlan $plan): array
    {
        $batch = CompetitionVideoBatch::create(['scheduling_event_id' => $event->id, 'programme_upload_plan_id' => $plan->id, 'crew_role_id' => CrewRole::where('code', 'competition-videographer')->value('id'), 'created_by_user_id' => $admin->id, 'status' => 'open']);
        $file = CompetitionVideoFile::create(['competition_video_batch_id' => $batch->id, 'scheduling_event_id' => $event->id, 'item_uuid' => $plan->snapshot['nodes'][2]['uuid'], 'original_filename' => 'FLOW_01_01.mp4', 'sha256' => str_repeat('a', 64), 'byte_count' => 10, 'storage_disk' => 'local', 'storage_key' => 'workflow/01.mp4', 'status' => 'reserved']);

        return [$batch, $file];
    }

    private function fixture(): array
    {
        $admin = User::factory()->admin()->create();
        $event = SchedulingEvent::create(['name' => 'Workspace test', 'event_type' => 'competition', 'event_date' => '2026-11-06']);
        $role = CrewRole::where('code', 'competition-videographer')->firstOrFail();
        $event->roleRequirements()->create(['crew_role_id' => $role->id, 'quantity' => 1]);
        $event->shifts()->create(['shift_date' => '2026-11-06', 'period' => 'morning']);
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $day = (string) Str::uuid();
        $section = (string) Str::uuid();
        $item = (string) Str::uuid();
        $snapshot = ['event_type' => 'competition', 'event_code' => 'FLOW', 'version' => 1, 'nodes' => [
            ['uuid' => $day, 'kind' => 'day', 'title' => 'Friday', 'date' => '2026-11-06'],
            ['uuid' => $section, 'kind' => 'section', 'number' => '01', 'title' => 'Jazz', 'parent_uuid' => $day],
            ['uuid' => $item, 'kind' => 'item', 'number' => '01', 'title' => 'Test dancer', 'parent_uuid' => $section],
        ]];
        $revision = $programme->revisions()->create(['version' => 1, 'confirmed_at' => now(), 'snapshot' => $snapshot]);
        $plan = ProgrammeUploadPlan::create(['programme_id' => $programme->id, 'programme_revision_id' => $revision->id, 'snapshot' => $snapshot, 'digest' => hash('sha256', json_encode($snapshot))]);

        return [$admin, $event, $programme, $plan];
    }
}
