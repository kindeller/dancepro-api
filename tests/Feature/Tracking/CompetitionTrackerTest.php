<?php

namespace Tests\Feature\Tracking;

use App\Features\CompetitionContacts\Models\CompetitionContact;
use App\Features\Crew\Models\CrewProfile;
use App\Features\Crew\Models\CrewRole;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Programmes\Actions\ConfirmProgramme;
use App\Features\Programmes\Actions\FinishPhotoUploads;
use App\Features\Programmes\Actions\PrepareProgramme;
use App\Features\Programmes\Actions\SaveProgrammeDraft;
use App\Features\Programmes\Models\CompetitionVideoBatch;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoContribution;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Programmes\Services\CompetitionVideoHolds;
use App\Features\Programmes\Services\CompetitionVideoUploads;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Models\CompetitionMediaDelivery;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Services\CompetitionTracker;
use App\Features\Venues\Models\Venue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompetitionTrackerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_event_tracker_has_separate_views_and_preserves_legacy_links_without_creating_tasks(): void
    {
        $f = $this->fixture();
        $before = ConcertTrackerTask::count();
        $this->actingAs($f['admin'])->get(route('admin.concert-tracker.index', ['kind' => 'competition', 'year' => 2026]))
            ->assertOk()->assertSee('Event tracker')->assertSee('Competition test')->assertSee('Organiser view')->assertSee('Photo progress by day &amp; section', false)->assertDontSee('tracker-day-progress')->assertDontSee('Communication schedule');
        $this->get(route('admin.concert-tracker.index', ['year' => 2026]))->assertOk()->assertSee('Studio view')->assertDontSee('Competition test');
        $this->get('/admin/concert-tracker?kind=competition&year=2026&phase=editing')->assertRedirect(route('admin.concert-tracker.index', ['kind' => 'competition', 'year' => 2026, 'phase' => 'editing']));
        $this->assertSame($before, ConcertTrackerTask::count());
        $this->get(route('admin.concert-tracker.index', ['kind' => 'invalid']))->assertSessionHasErrors('kind');
        $this->actingAs(User::factory()->crew()->create())->get(route('admin.concert-tracker.index', ['kind' => 'competition']))->assertForbidden();
    }

    public function test_photo_sections_need_every_role_and_unverified_files_reopen_readiness(): void
    {
        $f = $this->fixture();
        $p1 = $this->contribution($f, $f['p1']);
        $this->assertSame('0/1 sections ready', $this->row($f)['tasks']['photos']['label']);
        $p2 = $this->contribution($f, $f['p2']);
        $this->assertSame('complete', $this->row($f)['tasks']['photos']['key']);
        $file = ProgrammePhotoFile::create(['programme_photo_contribution_id' => $p1->id, 'programme_photo_gallery_id' => $f['gallery']->id,
            'client_photo_uuid' => (string) Str::uuid(), 'file_name' => 'new.jpg', 'byte_count' => 10, 'sha256' => str_repeat('a', 64), 'status' => 'reserved']);
        $this->assertSame('waiting', $this->row($f)['tasks']['photos']['key']);
        $file->update(['status' => 'verified', 'verified_at' => now(), 'storage_disk' => 'local', 'storage_key' => 'new.jpg']);
        $p2->update(['status' => 'waived', 'completed_at' => null, 'waived_at' => now()]);
        $row = $this->row($f);
        $this->assertSame('complete', $row['tasks']['photos']['key']);
        $this->assertSame('Ready with exceptions', $row['days']->first()['sections']->first()['label']);
    }

    public function test_video_completion_hold_unhold_and_unmatched_files_are_reflected_without_a_release_tick(): void
    {
        $f = $this->fixture();
        $batch = CompetitionVideoBatch::create(['scheduling_event_id' => $f['event']->id, 'programme_upload_plan_id' => $f['plan']->id, 'crew_role_id' => $f['video']->id, 'created_by_user_id' => $f['admin']->id, 'status' => 'open']);
        $file = CompetitionVideoFile::create(['competition_video_batch_id' => $batch->id, 'scheduling_event_id' => $f['event']->id, 'item_uuid' => $f['item'],
            'original_filename' => 'COMP_7_3.mp4', 'sha256' => str_repeat('a', 64), 'byte_count' => 10, 'storage_disk' => 'local', 'storage_key' => '2026/COMP/COMP_7_3.mp4', 'status' => 'reserved']);
        $row = $this->row($f);
        $this->assertSame('in_progress', $row['tasks']['videos']['key']);
        $this->assertFalse($row['tasks']['videos']['attention']);
        $file->update(['status' => 'verified', 'verified_at' => now()]);
        $this->assertStringContainsString('ready to complete', $this->row($f)['tasks']['follow_ups']['detail']);
        app(CompetitionVideoUploads::class)->complete($f['event'], $batch);
        $this->assertSame('complete', $this->row($f)['tasks']['videos']['key']);
        app(CompetitionVideoHolds::class)->set($f['event'], $f['admin'], $f['item'], true);
        $this->assertSame('1 HOLD', $this->row($f)['tasks']['videos']['label']);
        app(CompetitionVideoHolds::class)->set($f['event'], $f['admin'], $f['item'], false);
        $this->assertSame('complete', $this->row($f)['tasks']['videos']['key']);
        $file->update(['item_uuid' => null]);
        $this->assertStringContainsString('1 unmatched file', $this->row($f)['tasks']['follow_ups']['detail']);
    }

    public function test_programme_changes_stale_plans_and_role_service_exclusions_are_honest(): void
    {
        $f = $this->fixture();
        $f['event']->roleRequirements()->where('crew_role_id', $f['video']->id)->delete();
        $this->assertSame('not_required', $this->row($f)['tasks']['videos']['key']);
        $f['programme']->update(['draft_version' => 2]);
        $this->assertSame('Changes to confirm', $this->row($f)['tasks']['programme']['label']);
        $f['programme']->revisions()->create(['version' => 2, 'confirmed_at' => now(), 'snapshot' => $f['plan']->snapshot]);
        $row = $this->row($f);
        $this->assertSame('Confirmed', $row['tasks']['programme']['label']);
        $this->assertSame('failed', $row['tasks']['photos']['key']);
        $this->assertFalse($row['processComplete']);
    }

    public function test_shift_role_quantities_times_publication_and_acknowledgements_control_crew_readiness(): void
    {
        $f = $this->fixture();
        $f['event']->roleRequirements()->delete();
        $shift = $f['event']->shifts->first();
        $shift->roleRequirements()->create(['crew_role_id' => $f['p1']->id, 'quantity' => 2]);
        $this->assertSame('2 unfilled', $this->row($f)['tasks']['crew']['label']);
        $assignments = collect();
        foreach (range(1, 1) as $index) {
            $crew = CrewProfile::factory()->for(User::factory()->crew()->create())->create();
            $assignments->push($shift->assignments()->create(['crew_profile_id' => $crew->id, 'crew_role_id' => $f['p1']->id, 'status' => 'draft', 'acknowledgement_status' => 'not_acknowledged']));
        }
        $this->assertSame('1 unfilled', $this->row($f)['tasks']['crew']['label']);
        $shift->roleRequirements()->update(['quantity' => 1]);
        $this->assertSame('Times TBC', $this->row($f)['tasks']['crew']['label']);
        $shift->update(['posted_arrival_at' => '2026-11-06 07:15', 'starts_at' => '2026-11-06 08:00', 'estimated_finish_at' => '2026-11-06 12:00']);
        $this->assertSame('Pencilled', $this->row($f)['tasks']['crew']['label']);
        $this->assertSame([], $this->row($f)['tasks']['crew']['waitingCrew']);
        $shift->assignments()->update(['status' => 'published']);
        $this->assertSame('Awaiting acknowledgement', $this->row($f)['tasks']['crew']['label']);
        $afternoon = $f['event']->shifts()->create(['shift_date' => '2026-11-06', 'period' => 'afternoon',
            'posted_arrival_at' => '2026-11-06 12:30', 'starts_at' => '2026-11-06 13:00', 'estimated_finish_at' => '2026-11-06 18:00']);
        $afternoon->roleRequirements()->create(['crew_role_id' => $f['p1']->id, 'quantity' => 1]);
        $afternoon->assignments()->create(['crew_profile_id' => $crew->id, 'crew_role_id' => $f['p1']->id, 'status' => 'published', 'acknowledgement_status' => 'not_acknowledged']);
        $waiting = $this->row($f)['tasks']['crew']['waitingCrew'];
        $this->assertCount(1, $waiting);
        $this->assertCount(2, $waiting[0]['shifts']);
        $this->assertSame($crew->preferred_name ?: $crew->user->name, $waiting[0]['name']);
        $this->assertStringContainsString('Fri 6 Nov · Morning', $waiting[0]['shifts'][0]);
        $this->assertStringContainsString($f['p1']->name, $waiting[0]['shifts'][0]);
        $this->actingAs($f['admin'])->get(route('admin.concert-tracker.index', ['kind' => 'competition', 'year' => 2026]))
            ->assertOk()->assertSee('Waiting for '.$waiting[0]['name'])->assertSee('Afternoon');
        $shift->assignments()->update(['acknowledgement_status' => 'acknowledged']);
        $this->assertCount(1, $this->row($f)['tasks']['crew']['waitingCrew'][0]['shifts']);
        $afternoon->assignments()->update(['acknowledgement_status' => 'acknowledged']);
        $this->assertSame('READY', $this->row($f)['tasks']['crew']['label']);
        $this->assertSame([], $this->row($f)['tasks']['crew']['waitingCrew']);
    }

    public function test_year_phase_attention_and_cancelled_event_filters_and_finance_summary(): void
    {
        $f = $this->fixture();
        $this->contribution($f, $f['p1']);
        $this->contribution($f, $f['p2']);
        $this->actingAs($f['admin']);
        $page = app(CompetitionTracker::class)->page('organiser', 2026, 'editing', false);
        $this->assertSame(['photos', 'videos'], $page['definitions']->pluck('key')->all());
        $this->assertSame(['photos', 'videos'], $page['rows']->first()['tasks']->keys()->all());
        $this->assertSame(1, $page['summary']['open']);
        $this->assertSame(1, $page['summary']['complete']);
        $this->assertCount(0, app(CompetitionTracker::class)->page('date', 2025, 'all', false)['rows']);
        $page = app(CompetitionTracker::class)->page('date', 2026, 'all', false);
        $this->assertTrue($page['rows']->first()['tasks']['finance']['informational']);
        $this->assertFalse($page['rows']->first()['tasks']['finance']['attention']);
        $this->assertStringContainsString('GST included', $page['rows']->first()['tasks']['finance']['detail']);
        $this->assertCount(0, app(CompetitionTracker::class)->page('date', 2026, 'editing', true)['rows']);
        $f['event']->update(['cancelled_at' => now()]);
        $this->assertCount(0, app(CompetitionTracker::class)->page('date', 2026, 'all', false)['rows']);
    }

    public function test_linked_legacy_routines_require_all_clips_to_be_available_and_verified(): void
    {
        $f = $this->fixture();
        $collection = MediaCollection::create(['competition_id' => $f['event']->id, 'name' => 'Legacy routine', 'storage_disk' => 'local', 'storage_prefix' => 'legacy/', 'media_type' => 'video', 'status' => 'published', 'visibility' => 'customer', 'metadata' => ['item_uuid' => $f['item']]]);
        $asset = MediaAsset::create(['media_collection_id' => $collection->id, 'media_type' => 'video', 'storage_disk' => 'local', 'storage_key' => 'legacy.mp4', 'original_filename' => 'legacy.mp4', 'status' => 'available', 'is_visible' => true, 'verified_at' => now()]);
        $this->assertSame('complete', $this->row($f)['tasks']['videos']['key']);
        $second = MediaAsset::create(['media_collection_id' => $collection->id, 'media_type' => 'video', 'storage_disk' => 'local', 'storage_key' => 'legacy-b.mp4', 'original_filename' => 'legacy-b.mp4', 'status' => 'processing', 'is_visible' => true]);
        $this->assertSame('waiting', $this->row($f)['tasks']['videos']['key']);
        $second->update(['status' => 'available', 'verified_at' => now()]);
        $this->assertSame('complete', $this->row($f)['tasks']['videos']['key']);
        $asset->update(['is_visible' => false]);
        $this->assertSame('waiting', $this->row($f)['tasks']['videos']['key']);
    }

    public function test_invalid_historical_plan_is_reported_without_crashing_the_overview(): void
    {
        $f = $this->fixture();
        $f['plan']->update(['snapshot' => ['nodes' => []]]);
        $this->actingAs($f['admin'])->get(route('admin.concert-tracker.index', ['kind' => 'competition', 'year' => 2026]))->assertOk()->assertSee('Needs attention');
        $this->assertSame('failed', $this->row($f)['tasks']['photos']['key']);
    }

    public function test_source_pages_return_to_the_validated_competition_filter_context(): void
    {
        $f = $this->fixture();
        $context = ['kind' => 'competition', 'view' => 'organiser', 'year' => 2026, 'phase' => 'editing', 'attention' => 1];
        $this->actingAs($f['admin'])->get(route('admin.concert-tracker.index', $context))->assertOk();
        $this->get(route('admin.programmes.show', $f['event']))->assertOk()->assertSee('Back to event tracker')->assertSee(route('admin.concert-tracker.index', $context));
        $this->get(route('admin.media-revenue.show', ['competition', $f['event']->uuid]))->assertOk()->assertSee('Back to event tracker')->assertSee(route('admin.concert-tracker.index', $context));
        $this->get(route('admin.programmes.show', $f['event']))->assertSessionHas('competition_tracker_context', ['view' => 'organiser', 'year' => 2026, 'phase' => 'editing', 'attention' => true]);
    }

    public function test_competition_workflow_advances_from_setup_to_delivery_and_reopens_when_sources_change(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $contact = CompetitionContact::create(['name' => 'Workflow organiser', 'code' => 'FLOW', 'organiser_name' => 'Test organiser', 'organiser_email' => 'organiser@example.test', 'organiser_phone' => '0400000000', 'is_active' => true]);
        $venue = Venue::create(['name' => 'Workflow Theatre']);
        $this->actingAs($admin)->post(route('admin.scheduling-events.store'), [
            'name' => 'Competition workflow', 'event_type' => 'competition', 'competition_contact_id' => $contact->id,
            'organiser_name' => $contact->organiser_name, 'organiser_email' => $contact->organiser_email, 'organiser_phone' => $contact->organiser_phone, 'venue_id' => $venue->id,
            'roles' => ['competition-photographer-p1', 'competition-photographer-p2', 'competition-videographer'],
            'days' => [['date' => '2026-11-06', 'morning' => true, 'afternoon' => true, 'setup_period' => 'morning', 'set_down_period' => 'afternoon']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $event = SchedulingEvent::where('name', 'Competition workflow')->firstOrFail();
        $f = compact('admin', 'event');
        $this->assertSame('complete', $this->row($f)['tasks']['event_details']['key']);
        $this->assertSame('Not received', $this->row($f)['tasks']['programme']['label']);
        $this->assertFalse($this->row($f)['processComplete']);

        $programme = app(PrepareProgramme::class)->execute($event, $admin);
        $day = $programme->draftNodes()[0]['uuid'];
        $section = (string) Str::uuid();
        $item = (string) Str::uuid();
        $nodes = [
            ['uuid' => $day, 'kind' => 'day', 'title' => 'Friday', 'date' => '2026-11-06'],
            ['uuid' => $section, 'kind' => 'section', 'title' => 'Jazz', 'number' => '07', 'parent_uuid' => $day],
            ['uuid' => $item, 'kind' => 'item', 'title' => 'Jessica', 'number' => '03', 'parent_uuid' => $section],
        ];
        $programme = app(SaveProgrammeDraft::class)->execute($programme, $admin, $programme->draft_version, $nodes);
        $revision = app(ConfirmProgramme::class)->execute($programme, $admin, $programme->draft_version);
        $plan = ProgrammeUploadPlan::create(['programme_id' => $programme->id, 'programme_revision_id' => $revision->id, 'snapshot' => $revision->snapshot, 'digest' => hash('sha256', json_encode($revision->snapshot))]);
        ProgrammePhotoGallery::create(['scheduling_event_id' => $event->id, 'programme_upload_plan_id' => $plan->id]);
        $this->assertSame('Confirmed', $this->row($f)['tasks']['programme']['label']);

        $event->update(['availability_status' => 'closed']);
        $shifts = $event->shifts;
        $this->assertSame(['morning', 'afternoon'], $shifts->pluck('period')->map(fn ($period) => $period->value)->all());
        $this->patch(route('admin.scheduling-events.times', $event), ['shifts' => [
            ['uuid' => $shifts[0]->uuid, 'start_time' => '09:00', 'finish_time' => '12:00'],
            ['uuid' => $shifts[1]->uuid, 'start_time' => '13:00', 'finish_time' => '17:00'],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($shifts[0]->fresh()->posted_arrival_at);
        $crew = collect();
        foreach ($event->roleRequirements as $requirement) {
            $profile = CrewProfile::factory()->for(User::factory()->crew()->create())->create();
            $profile->roles()->attach($requirement->crew_role_id, ['status' => 'approved']);
            $crew->put($requirement->crew_role_id, $profile);
            foreach ($shifts as $shift) {
                $shift->availabilityResponses()->create(['crew_profile_id' => $profile->id, 'status' => 'available', 'responded_at' => now()]);
                $this->putJson(route('admin.scheduling-shifts.roles.assignment', [$shift, $requirement->crewRole]), ['crew_profile_uuid' => $profile->uuid])->assertOk();
            }
        }
        $this->assertSame('Pencilled', $this->row($f)['tasks']['crew']['label']);
        $this->post(route('admin.scheduling-events.roster.publish', $event))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Awaiting acknowledgement', $this->row($f)['tasks']['crew']['label']);
        $this->assertCount(3, $this->row($f)['tasks']['crew']['waitingCrew']);
        foreach ($event->shifts()->with('assignments')->get()->flatMap->assignments as $assignment) {
            $this->actingAs($crew[$assignment->crew_role_id]->user)->post(route('crew.assignments.acknowledge', $assignment))->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame('READY', $this->row($f)['tasks']['crew']['label']);
        $this->actingAs($admin);
        $photoRoles = $event->roleRequirements->filter(fn ($requirement) => str_contains($requirement->crewRole->code, 'photographer'));
        foreach ($photoRoles as $requirement) {
            app(FinishPhotoUploads::class)->execute($event, $admin, ['plan_uuid' => $plan->uuid, 'role_uuid' => $requirement->crewRole->uuid]);
        }
        $this->assertSame('complete', $this->row($f)['tasks']['photos']['key']);

        // Upload verification is covered separately; this fixture starts at its recorded result.
        $role = CrewRole::where('code', 'competition-videographer')->firstOrFail();
        $batch = CompetitionVideoBatch::create(['scheduling_event_id' => $event->id, 'programme_upload_plan_id' => $plan->id, 'crew_role_id' => $role->id, 'created_by_user_id' => $admin->id, 'status' => 'open']);
        CompetitionVideoFile::create(['competition_video_batch_id' => $batch->id, 'scheduling_event_id' => $event->id, 'item_uuid' => $item, 'original_filename' => 'FLOW_07_03.mp4', 'sha256' => str_repeat('a', 64), 'byte_count' => 10, 'storage_disk' => 'local', 'storage_key' => 'workflow/03.mp4', 'status' => 'verified', 'verified_at' => now()]);
        $this->assertFalse($this->row($f)['processComplete']);
        app(CompetitionVideoUploads::class)->complete($event, $batch);
        $asset = MediaAsset::where('original_filename', 'FLOW_07_03.mp4')->firstOrFail();
        $this->assertTrue($asset->is_visible);
        $this->assertSame('customer', $asset->collection->visibility->value);
        $this->assertFalse($this->row($f)['processComplete']);
        // The final review/send step now also belongs to event completion.
        CompetitionMediaDelivery::create(['scheduling_event_id' => $event->id, 'audience' => 'organiser', 'email' => 'organiser@example.test', 'email_hash' => hash('sha256', 'organiser@example.test'), 'subject' => 'Media ready', 'metadata' => [], 'status' => 'sent', 'sent_at' => now(), 'expires_at' => now()->addMonths(3)]);
        $this->assertTrue($this->row($f)['processComplete']);
        $this->assertTrue($this->row($f)['tasks']['finance']['informational']);
        $this->get(route('admin.media-revenue.show', ['competition', $event->uuid]))->assertOk();
        app(CompetitionVideoHolds::class)->set($event, $admin, $item, true);
        $this->assertFalse($asset->fresh()->is_visible);
        $this->assertFalse($this->row($f)['processComplete']);
        app(CompetitionVideoHolds::class)->set($event, $admin, $item, false);
        $this->assertTrue($asset->fresh()->is_visible);
        $this->assertTrue($this->row($f)['processComplete']);

        $followUpUrl = route('admin.competition-tracker.tasks.update', [$event, 'photos']);
        $this->patchJson($followUpUrl, ['panel' => 'follow_up', 'follow_up_status' => 'open', 'follow_up_date' => null, 'note' => 'Check a reported missing photo.'])->assertOk();
        $this->assertFalse($this->row($f)['processComplete']);
        $this->get(route('admin.competition-tracker.tasks.show', [$event, 'follow_ups']))->assertOk()->assertSee('Check a reported missing photo.');
        $this->patchJson($followUpUrl, ['panel' => 'follow_up', 'follow_up_status' => 'resolved', 'follow_up_date' => null])->assertOk();
        $this->assertTrue($this->row($f)['processComplete']);
        $programme = app(SaveProgrammeDraft::class)->execute($programme, $admin, $programme->draft_version, $nodes);
        $this->assertSame('Changes to confirm', $this->row($f)['tasks']['programme']['label']);
        $this->assertFalse($this->row($f)['processComplete']);
    }

    private function row(array $f): array
    {
        return app(CompetitionTracker::class)->page('date', 2026, 'all', false)['rows']->firstWhere('event.id', $f['event']->id);
    }

    private function contribution(array $f, CrewRole $role): ProgrammePhotoContribution
    {
        return ProgrammePhotoContribution::create(['programme_upload_plan_id' => $f['plan']->id, 'item_uuid' => $f['item'], 'crew_role_id' => $role->id, 'assignment_uuids' => [], 'status' => 'complete', 'completed_at' => now()]);
    }

    private function fixture(): array
    {
        $admin = User::factory()->admin()->create();
        $contact = CompetitionContact::create(['name' => 'Competition organiser', 'code' => 'COMP', 'organiser_name' => 'Test organiser', 'organiser_email' => 'organiser@example.test', 'organiser_phone' => '0400000000', 'is_active' => true]);
        $event = SchedulingEvent::create(['name' => 'Competition test', 'event_type' => 'competition', 'event_date' => '2026-11-06', 'competition_contact_id' => $contact->id, 'venue_id' => Venue::create(['name' => 'Test Theatre'])->id]);
        $p1 = CrewRole::where('code', 'competition-photographer-p1')->firstOrFail();
        $p2 = CrewRole::where('code', 'competition-photographer-p2')->firstOrFail();
        $video = CrewRole::where('code', 'competition-videographer')->firstOrFail();
        foreach ([$p1, $p2, $video] as $role) {
            $event->roleRequirements()->create(['crew_role_id' => $role->id, 'quantity' => 1]);
        }
        $event->shifts()->create(['shift_date' => '2026-11-06', 'period' => 'morning']);
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $day = (string) Str::uuid();
        $section = (string) Str::uuid();
        $item = (string) Str::uuid();
        $snapshot = ['event_type' => 'competition', 'event_code' => 'COMP1126', 'nodes' => [
            ['uuid' => $day, 'kind' => 'day', 'title' => 'Friday', 'date' => '2026-11-06'],
            ['uuid' => $section, 'kind' => 'section', 'title' => 'Jazz', 'number' => '7', 'parent_uuid' => $day],
            ['uuid' => $item, 'kind' => 'item', 'title' => 'Jessica', 'number' => '3', 'parent_uuid' => $section],
        ]];
        $revision = $programme->revisions()->create(['version' => 1, 'confirmed_at' => now(), 'snapshot' => $snapshot]);
        $plan = ProgrammeUploadPlan::create(['programme_id' => $programme->id, 'programme_revision_id' => $revision->id, 'digest' => hash('sha256', json_encode($snapshot)), 'snapshot' => $snapshot]);
        $gallery = ProgrammePhotoGallery::create(['scheduling_event_id' => $event->id, 'programme_upload_plan_id' => $plan->id]);

        return compact('admin', 'event', 'programme', 'plan', 'gallery', 'p1', 'p2', 'video', 'day', 'section', 'item');
    }
}
