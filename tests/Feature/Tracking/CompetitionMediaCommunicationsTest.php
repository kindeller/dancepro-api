<?php

namespace Tests\Feature\Tracking;

use App\Features\Crew\Models\CrewRole;
use App\Features\Customers\Actions\SendGuestGalleryReleaseNotifications;
use App\Features\Customers\Models\CustomerCompetitionRegistration;
use App\Features\Customers\Models\CustomerDancer;
use App\Features\Customers\Models\CustomerEngagementEvent;
use App\Features\Customers\Models\GuestGalleryRegistration;
use App\Features\Customers\Notifications\GuestGalleryReleased;
use App\Features\Customers\Services\RecommendationUnread;
use App\Features\Programmes\Models\CompetitionGallerySetting;
use App\Features\Programmes\Models\CompetitionProgrammeAddition;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammePhotoContribution;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Models\ProgrammeUploadPlan;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Tracking\Jobs\SendCompetitionMediaDelivery;
use App\Features\Tracking\Mail\CompetitionMediaReady;
use App\Features\Tracking\Models\CompetitionMediaDelivery;
use App\Features\Tracking\Services\CompetitionMediaCommunications;
use App\Features\Tracking\Services\CompetitionOrganiserMedia;
use App\Features\Tracking\Services\CompetitionTrackerMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompetitionMediaCommunicationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    public function test_final_review_waits_for_end_and_all_required_media_and_has_three_versions(): void
    {
        $f = $this->competition();
        $admin = User::factory()->admin()->create();
        $service = app(CompetitionMediaCommunications::class);
        $this->assertTrue($service->readiness($f['event'])['ready']);
        $this->actingAs($admin)->get(route('admin.competition-media-communications.show', $f['event']))->assertOk()->assertSee('Guest message preview')->assertSee('Account message preview')->assertSee('Organiser message preview')->assertSee('4.3 Media-ready messages');
        $f['event']->shifts()->update(['shift_date' => today()->addDay()->toDateString(), 'estimated_finish_at' => null]);
        $this->assertFalse($service->readiness($f['event'])['ready']);
        $this->post(route('admin.competition-media-communications.send', $f['event']), ['digest' => $service->digest($f['event']), 'spiel' => 'Share these memories.'])->assertStatus(409);
        $this->assertDatabaseCount('competition_media_deliveries', 0);
        $f['event']->shifts()->update(['shift_date' => today()->subDay()->toDateString()]);
        $f['photo']->update(['status' => 'reserved']);
        $this->assertFalse($service->readiness($f['event'])['ready']);
    }

    public function test_guest_opening_is_once_only_branded_and_never_sent_to_accounts(): void
    {
        $f = $this->competition();
        $guest = $this->guest($f['event'], 'guest@example.test');
        $user = User::factory()->customer()->create();
        $this->guest($f['event'], $user->email);
        $action = app(SendGuestGalleryReleaseNotifications::class);
        $this->assertSame(1, $action->execute($f['event']));
        $this->assertSame(0, $action->execute($f['event']));
        Notification::assertSentOnDemand(GuestGalleryReleased::class);
        Notification::assertNotSentTo($user, GuestGalleryReleased::class);
        $mail = (new GuestGalleryReleased($guest))->toMail(new AnonymousNotifiable);
        $html = view($mail->view['html'], $mail->viewData)->render();
        $this->assertStringContainsString('24 hours after', $html);
        $this->assertStringContainsString('New to DancePro?', $html);
        $this->assertStringContainsString('dancepro-logo-inverse', $html);
        $user2 = User::factory()->customer()->create(['email' => 'guest@example.test']);
        $this->assertFalse((new GuestGalleryReleased($guest))->shouldSend($user2, 'mail'));
    }

    public function test_empty_ready_sections_do_not_send_opening_email(): void
    {
        $f = $this->competition();
        $f['photo']->delete();
        $this->guest($f['event'], 'guest@example.test');
        $this->assertSame(0, app(SendGuestGalleryReleaseNotifications::class)->execute($f['event']));
        Notification::assertNothingSent();
    }

    public function test_manual_send_freezes_recipients_is_idempotent_and_creates_account_notification(): void
    {
        $f = $this->competition();
        $user = User::factory()->customer()->create();
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $f['event']->id, 'access_verified_at' => now()]);
        $this->guest($f['event'], $user->email);
        $this->guest($f['event'], 'guest@example.test');
        $service = app(CompetitionMediaCommunications::class);
        $admin = User::factory()->admin()->create();
        $this->assertSame(3, $service->send($f['event'], $admin, 'Our event is ready!', $service->digest($f['event'])));
        Queue::assertPushed(SendCompetitionMediaDelivery::class, 3);
        $this->assertSame(0, $service->send($f['event'], $admin, 'Changed text', $service->digest($f['event'])));
        $account = CompetitionMediaDelivery::where('audience', 'account')->sole();
        (new SendCompetitionMediaDelivery($account->id))->handle($service);
        (new SendCompetitionMediaDelivery($account->id))->handle($service);
        Mail::assertSent(CompetitionMediaReady::class, 1);
        $this->assertDatabaseHas('customer_inbox_notifications', ['user_id' => $user->id, 'source_key' => 'competition-media:'.$account->uuid]);
        $this->assertSame('sent', $account->fresh()->status);
        $this->guest($f['event'], 'late@example.test');
        $this->assertSame(0, $service->send($f['event'], $admin, 'Changed text', $service->digest($f['event'])));
        $this->assertDatabaseCount('competition_media_deliveries', 3);
        $this->assertCount(3, $service->page($f['event'])['recipients']);
        $organiser = CompetitionMediaDelivery::where('audience', 'organiser')->sole();
        $this->assertStringContainsString('Our event is ready!', (new CompetitionMediaReady($organiser))->render());
    }

    public function test_changed_readiness_fails_delivery_without_email_and_retry_can_recover(): void
    {
        $f = $this->competition();
        $service = app(CompetitionMediaCommunications::class);
        $admin = User::factory()->admin()->create();
        $service->send($f['event'], $admin, 'Ready', $service->digest($f['event']));
        $delivery = CompetitionMediaDelivery::sole();
        $f['photo']->update(['status' => 'reserved']);
        try {
            (new SendCompetitionMediaDelivery($delivery->id))->handle($service);
            $this->fail('Expected readiness failure.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('readiness changed', $exception->getMessage());
        }
        $this->assertSame('failed', $delivery->fresh()->status);
        Mail::assertNothingSent();
        $f['photo']->update(['status' => 'verified']);
        $this->assertSame(1, $service->send($f['event'], $admin, 'Ready', $service->digest($f['event'])));
        (new SendCompetitionMediaDelivery($delivery->id))->handle($service);
        $this->assertSame('complete', $service->status($f['event'])['key']);
    }

    public function test_stale_recipient_preview_cannot_send(): void
    {
        $f = $this->competition();
        $service = app(CompetitionMediaCommunications::class);
        $digest = $service->digest($f['event']);
        $this->guest($f['event'], 'new@example.test');
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.competition-media-communications.send', $f['event']), ['digest' => $digest, 'spiel' => 'Ready'])->assertStatus(409);
        Queue::assertNothingPushed();
    }

    public function test_recommended_badges_clear_only_allowed_routines_and_preserve_support_read_state(): void
    {
        $f = $this->competition();
        $user = User::factory()->customer()->create();
        CustomerDancer::create(['user_id' => $user->id, 'name' => 'Jessica Smith']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $f['event']->id, 'access_verified_at' => now()]);
        $this->actingAs($user)->get(route('customer.media.index'))->assertOk()->assertSee('data-recommendation-count="total"', false);
        $this->get(route('customer.competitions.recommended', $f['event']))->assertOk()->assertSee('New routine, not seen')->assertSee('IntersectionObserver');
        $service = app(RecommendationUnread::class);
        request()->attributes->remove('recommendation_unread_'.$user->id);
        $this->assertSame(1, $service->counts($user)['total']);
        request()->attributes->set('support_session', true);
        $service->markSeen($user, $f['event'], [$f['item']]);
        $this->assertDatabaseCount('customer_engagement_events', 0);
        request()->attributes->remove('support_session');
        $this->postJson(route('customer.competitions.recommended.seen', $f['event']), ['routines' => [$f['item'], (string) Str::uuid()]])->assertOk()->assertJsonPath('data.total', 0);
        $this->assertSame(1, CustomerEngagementEvent::where('action', 'recommendation_seen')->count());
        $this->actingAs(User::factory()->customer()->create())->postJson(route('customer.competitions.recommended.seen', $f['event']), ['routines' => [$f['item']]])->assertForbidden();
    }

    public function test_registered_customer_without_matches_can_browse_full_event_from_my_events(): void
    {
        $f = $this->competition();
        $user = User::factory()->customer()->create();
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $f['event']->id, 'access_verified_at' => now()]);
        $this->actingAs($user)->get(route('customer.media.index', ['tab' => 'events']))->assertOk()->assertSee($f['event']->name)->assertSee(route('customer.competitions.show', $f['event']), false);
        $this->get(route('customer.competitions.show', $f['event']))->assertOk()->assertSee('Jazz 12 &amp; Under', false);
    }

    public function test_organiser_top_pics_are_private_event_scoped_and_zip_contains_licence(): void
    {
        $f = $this->competition();
        $foreign = $this->competition();
        $f['photo']->update(['is_top_pic' => true]);
        $foreign['photo']->update(['is_top_pic' => true]);
        $service = app(CompetitionMediaCommunications::class);
        $service->send($f['event'], User::factory()->admin()->create(), 'Ready', $service->digest($f['event']));
        $delivery = CompetitionMediaDelivery::sole();
        $delivery->update(['status' => 'sent', 'sent_at' => now()]);
        $media = app(CompetitionOrganiserMedia::class);
        $this->get(route('competition-organiser.top-pics', $delivery))->assertForbidden();
        $this->get($media->link($delivery, 'top-pics'))->assertOk()->assertSee('Download album')->assertSee('Copyright remains');
        $this->get($media->link($delivery, 'download', ['photo' => $foreign['photo']->uuid]))->assertNotFound();
        $this->get($media->link($delivery, 'qr'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $response = $media->archive($delivery);
        $path = $response->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame(2, $zip->numFiles);
        $this->assertStringContainsString('Copyright remains', $zip->getFromName('README - Media licence.txt'));
        $this->assertFalse($zip->locateName($foreign['photo']->uuid.'-'.$foreign['photo']->file_name));
        $zip->close();
        unlink($path);
        $this->assertSame(1, $delivery->fresh()->metadata['top_pics_downloads']['count']);
        $this->assertSame(1, $delivery->fresh()->metadata['top_pics_downloads']['last_file_count']);
        $delivery->update(['audience' => 'guest']);
        $this->get($media->link($delivery, 'top-pics'))->assertNotFound();
    }

    public function test_skipped_earlier_section_lists_missing_photographer_roles(): void
    {
        $f = $this->competition();
        $nodes = $f['plan']->snapshot['nodes'];
        $section = (string) Str::uuid();
        $item = (string) Str::uuid();
        $nodes[] = ['uuid' => $section, 'kind' => 'section', 'number' => '8', 'title' => 'Tap', 'parent_uuid' => $nodes[0]['uuid']];
        $nodes[] = ['uuid' => $item, 'kind' => 'item', 'number' => '1', 'title' => 'Taylor', 'parent_uuid' => $section];
        // Added sections may be appended after later sections in the flat snapshot.
        // The caution must follow the programme's dates/numbers, not JSON order.
        $nodes = [$nodes[0], $nodes[3], $nodes[4], $nodes[1], $nodes[2]];
        $f['plan']->update(['snapshot' => array_replace($f['plan']->snapshot, ['nodes' => $nodes])]);
        foreach (CrewRole::whereIn('code', ['competition-photographer-p1', 'competition-photographer-p2'])->get() as $role) {
            ProgrammePhotoContribution::create(['programme_upload_plan_id' => $f['plan']->id, 'item_uuid' => $item, 'crew_role_id' => $role->id, 'assignment_uuids' => [], 'status' => 'complete', 'completed_at' => now()]);
        }
        $first = ProgrammePhotoContribution::where('programme_upload_plan_id', $f['plan']->id)->where('item_uuid', $f['item'])->first();
        $first->update(['status' => 'receiving', 'completed_at' => null]);
        $issues = app(CompetitionTrackerMedia::class)->forEvent($f['event'], $f['programme'])['issues'];
        $this->assertCount(1, $issues->where('tone', 'caution'));
        $this->assertStringContainsString('later sections are ready', $issues->first()['label']);
        $first->update(['status' => 'complete', 'completed_at' => now()]);
        $this->assertCount(0, app(CompetitionTrackerMedia::class)->forEvent($f['event'], $f['programme'])['issues']->where('tone', 'caution'));
    }

    public function test_email_opt_out_keeps_account_notification_and_guest_unsubscribe_is_skipped(): void
    {
        $f = $this->competition();
        $user = User::factory()->customer()->create();
        $user->customerProfile()->create(['preferences' => ['media_ready_email' => false]]);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $f['event']->id, 'access_verified_at' => now()]);
        $guest = $this->guest($f['event'], 'guest@example.test');
        $service = app(CompetitionMediaCommunications::class);
        $service->send($f['event'], User::factory()->admin()->create(), 'Ready', $service->digest($f['event']));
        $guest->update(['unsubscribed_at' => now()]);
        foreach (CompetitionMediaDelivery::whereIn('audience', ['account', 'guest'])->get() as $delivery) {
            (new SendCompetitionMediaDelivery($delivery->id))->handle($service);
        }
        Mail::assertNothingSent();
        $this->assertDatabaseHas('customer_inbox_notifications', ['user_id' => $user->id, 'email_status' => 'disabled']);
        $this->assertSame('skipped', CompetitionMediaDelivery::where('audience', 'guest')->sole()->status);
    }

    public function test_new_matching_routine_becomes_unseen_after_previous_routine_is_seen(): void
    {
        $f = $this->competition();
        $user = User::factory()->customer()->create();
        CustomerDancer::create(['user_id' => $user->id, 'name' => 'Jessica Smith']);
        CustomerCompetitionRegistration::create(['user_id' => $user->id, 'scheduling_event_id' => $f['event']->id, 'access_verified_at' => now()]);
        $this->actingAs($user)->postJson(route('customer.competitions.recommended.seen', $f['event']), ['routines' => [$f['item']]])->assertOk()->assertJsonPath('data.total', 0);
        $new = (string) Str::uuid();
        $snapshot = $f['plan']->snapshot;
        $snapshot['nodes'][] = ['uuid' => $new, 'kind' => 'item', 'number' => '4', 'title' => 'Jessica Smith', 'parent_uuid' => $f['section']];
        $f['plan']->update(['snapshot' => $snapshot]);
        foreach (CrewRole::whereIn('code', ['competition-photographer-p1', 'competition-photographer-p2'])->get() as $role) {
            $contribution = ProgrammePhotoContribution::create(['programme_upload_plan_id' => $f['plan']->id, 'item_uuid' => $new, 'crew_role_id' => $role->id, 'assignment_uuids' => [], 'status' => 'complete', 'completed_at' => now()]);
            if ($role->code === 'competition-photographer-p1') {
                $f['photo']->replicate(['uuid', 'client_photo_uuid'])->fill(['programme_photo_contribution_id' => $contribution->id, 'client_photo_uuid' => (string) Str::uuid()])->save();
            }
        }
        $this->get(route('customer.competitions.recommended', $f['event']))->assertOk()->assertSee('New routine, not seen');
        $this->postJson(route('customer.competitions.recommended.seen', $f['event']), ['routines' => [$new]])->assertOk()->assertJsonPath('data.total', 0);
        $this->assertSame(2, CustomerEngagementEvent::where('action', 'recommendation_seen')->count());
    }

    public function test_changed_access_link_rejects_stale_preview_and_failed_retry_uses_current_review(): void
    {
        $f = $this->competition();
        $service = app(CompetitionMediaCommunications::class);
        $admin = User::factory()->admin()->create();
        $service->send($f['event'], $admin, 'Original wording', $service->digest($f['event']));
        $delivery = CompetitionMediaDelivery::sole();
        CompetitionGallerySetting::where('scheduling_event_id', $f['event']->id)->update(['login_code_hash' => Hash::make('NEW-CODE')]);
        try {
            (new SendCompetitionMediaDelivery($delivery->id))->handle($service);
            $this->fail('Expected changed access to stop delivery.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('readiness changed', $exception->getMessage());
        }
        Mail::assertNothingSent();
        $this->assertSame(1, $service->send($f['event'], $admin, 'Reviewed wording', $service->digest($f['event'])));
        $this->assertSame('Reviewed wording', $delivery->fresh()->metadata['spiel']);
        $this->assertSame($service->readiness($f['event'])['sharing_link'], $delivery->fresh()->metadata['join']);
        (new SendCompetitionMediaDelivery($delivery->id))->handle($service);
        Mail::assertSent(CompetitionMediaReady::class, 1);
    }

    public function test_large_album_browsing_does_not_exhaust_the_separate_zip_limit(): void
    {
        $f = $this->competition();
        $f['photo']->update(['is_top_pic' => true]);
        $delivery = CompetitionMediaDelivery::create(['scheduling_event_id' => $f['event']->id, 'audience' => 'organiser', 'email' => 'organiser@example.test', 'email_hash' => hash('sha256', 'organiser@example.test'), 'subject' => 'Ready', 'metadata' => [], 'status' => 'sent', 'sent_at' => now(), 'expires_at' => now()->addMonths(3)]);
        $media = app(CompetitionOrganiserMedia::class);
        $url = $media->link($delivery, 'photo', ['photo' => $f['photo']->uuid]);
        for ($i = 0; $i < 100; $i++) {
            $this->get($url)->assertOk();
        }
        $response = $this->get($media->link($delivery, 'archive'))->assertOk()->assertDownload('released-competition-top-pics.zip');
        unlink($response->baseResponse->getFile()->getPathname());
    }

    public function test_only_added_competitor_photos_can_trigger_the_guest_opening_message(): void
    {
        $f = $this->competition();
        $new = (string) Str::uuid();
        CompetitionProgrammeAddition::create(['programme_upload_plan_id' => $f['plan']->id, 'node_uuid' => $new, 'node' => ['uuid' => $new, 'kind' => 'item', 'number' => '4', 'title' => 'Extra competitor', 'parent_uuid' => $f['section']]]);
        foreach (CrewRole::whereIn('code', ['competition-photographer-p1', 'competition-photographer-p2'])->get() as $role) {
            $contribution = ProgrammePhotoContribution::create(['programme_upload_plan_id' => $f['plan']->id, 'item_uuid' => $new, 'crew_role_id' => $role->id, 'assignment_uuids' => [], 'status' => 'complete', 'completed_at' => now()]);
            if ($role->code === 'competition-photographer-p1') {
                $f['photo']->update(['programme_photo_contribution_id' => $contribution->id]);
            }
        }
        $this->guest($f['event'], 'guest@example.test');
        $this->assertSame(1, app(SendGuestGalleryReleaseNotifications::class)->execute($f['event']));
        Notification::assertSentOnDemand(GuestGalleryReleased::class);
    }

    public function test_all_empty_or_waived_work_cannot_claim_that_media_is_ready_to_order(): void
    {
        $f = $this->competition();
        $f['photo']->delete();
        ProgrammePhotoContribution::where('programme_upload_plan_id', $f['plan']->id)->update(['status' => 'waived', 'waived_at' => now()]);
        $readiness = app(CompetitionMediaCommunications::class)->readiness($f['event']);
        $this->assertFalse($readiness['ready']);
        $this->assertContains('No customer media is available to order yet.', $readiness['blockers']);
    }

    private function guest(SchedulingEvent $event, string $email): GuestGalleryRegistration
    {
        return GuestGalleryRegistration::create(['scheduling_event_id' => $event->id, 'email' => $email, 'email_hash' => hash('sha256', $email), 'consent_at' => now()]);
    }

    private function competition(): array
    {
        $event = SchedulingEvent::create(['name' => 'Released competition', 'event_type' => 'competition', 'event_date' => today()->subDay()]);
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $day = (string) Str::uuid();
        $section = (string) Str::uuid();
        $item = (string) Str::uuid();
        $snapshot = ['event_type' => 'competition', 'event_code' => 'EDC926', 'nodes' => [
            ['uuid' => $day, 'kind' => 'day', 'date' => today()->subDay()->toDateString(), 'title' => 'Wednesday'],
            ['uuid' => $section, 'kind' => 'section', 'number' => '7', 'title' => 'Jazz 12 & Under', 'parent_uuid' => $day],
            ['uuid' => $item, 'kind' => 'item', 'number' => '3', 'title' => 'Jessica Smith', 'parent_uuid' => $section],
        ]];
        $revision = $programme->revisions()->create(['version' => 1, 'confirmed_at' => now(), 'snapshot' => $snapshot]);
        $plan = ProgrammeUploadPlan::create([
            'programme_id' => $programme->id, 'programme_revision_id' => $revision->id,
            'digest' => hash('sha256', json_encode($snapshot)), 'snapshot' => $snapshot,
        ]);
        $gallery = ProgrammePhotoGallery::create(['scheduling_event_id' => $event->id, 'programme_upload_plan_id' => $plan->id]);
        $event->shifts()->create(['shift_date' => today()->subDay(), 'period' => 'morning']);
        $contribution = null;
        foreach (['competition-photographer-p1', 'competition-photographer-p2'] as $code) {
            $role = CrewRole::where('code', $code)->firstOrFail();
            $event->roleRequirements()->create(['crew_role_id' => $role->id, 'quantity' => 1]);
            $current = ProgrammePhotoContribution::create([
                'programme_upload_plan_id' => $plan->id, 'item_uuid' => $item, 'crew_role_id' => $role->id,
                'assignment_uuids' => [], 'status' => 'complete', 'completed_at' => now(),
            ]);
            $contribution ??= $current;
        }
        $bytes = $this->jpeg();
        Storage::disk('local')->put('guest-competition/photo.jpg', $bytes);
        $photo = ProgrammePhotoFile::create([
            'programme_photo_contribution_id' => $contribution->id, 'programme_photo_gallery_id' => $gallery->id,
            'client_photo_uuid' => (string) Str::uuid(), 'file_name' => 'photo.jpg', 'byte_count' => strlen($bytes),
            'sha256' => hash('sha256', $bytes), 'status' => 'verified', 'verified_at' => now(),
            'storage_disk' => 'local', 'storage_key' => 'guest-competition/photo.jpg',
        ]);
        CompetitionGallerySetting::create([
            'scheduling_event_id' => $event->id, 'version' => 1, 'login_code_hash' => Hash::make('EVENT-GALLERY'),
        ]);

        $event->update(['organiser_email' => 'organiser@example.test']);

        return compact('event', 'programme', 'plan', 'gallery', 'section', 'item', 'photo');
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(320, 240);
        imagefill($image, 0, 0, imagecolorallocate($image, 70, 100, 140));
        ob_start();
        imagejpeg($image);
        $bytes = ob_get_clean();
        unset($image);

        return $bytes;
    }
}
