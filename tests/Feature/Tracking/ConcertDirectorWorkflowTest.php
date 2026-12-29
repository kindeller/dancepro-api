<?php

namespace Tests\Feature\Tracking;

use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Models\ConcertAccessGrant;
use App\Features\Concerts\Models\ConcertDirectorReview;
use App\Features\Concerts\Services\ConcertDirectorReviews;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Customers\Services\CustomerConcertAccess;
use App\Features\Customers\Services\StudioCommunicationHistory;
use App\Features\Families\Models\CustomerFamily;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Services\ConcertPhotoReleases;
use App\Features\Programmes\Models\ConcertVideoBatch;
use App\Features\Programmes\Models\Programme;
use App\Features\Programmes\Models\ProgrammeSource;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\StudioBilling\Models\StudioInvoice;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Features\Studios\Models\StudioEventFile;
use App\Features\Tracking\Jobs\SendConcertFamilyHandover;
use App\Features\Tracking\Jobs\SendConcertTrackerEmail;
use App\Features\Tracking\Mail\ConcertTrackerMessage;
use App\Features\Tracking\Models\ConcertTrackerEmailDelivery;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Services\ConcertApprovalEmails;
use App\Features\Tracking\Services\ConcertFamilyHandoverEmails;
use App\Features\Tracking\Services\ConcertPhotoUploadStatus;
use App\Features\Tracking\Services\ConcertQualityChecklist;
use App\Features\Tracking\Services\ConcertTracker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConcertDirectorWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_director_review_corrections_email_and_release_are_linked(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture();
        $initial = app(ConcertTracker::class)->detail($event, 'director_corrections')['status'];
        $this->assertSame('Pending', $initial['label']);
        $this->assertSame('ready', $initial['tone']);
        $reviewUrl = route('customer.concert-review.show', $event);
        $releaseUrl = route('customer.concert-review.release', $event);
        $payload = ['revision' => 0, 'batch_uuid' => $batch->uuid, 'confirm_release' => true];
        $outsider = User::factory()->customer()->create();
        $this->actingAs($outsider)->get($reviewUrl)->assertForbidden();
        $this->post($releaseUrl, $payload)->assertForbidden();
        $this->actingAs($director)->get($reviewUrl)->assertOk()->assertSee('Release concert video')->assertDontSee('Access Code:')
            ->assertSee('Concert approval requirements')->assertSee('Watch the performance')->assertSee('Concert playlist')
            ->assertSee('Download manager')->assertSee('Downloads available after release')->assertDontSee('data-concert-download=', false)
            ->assertSee('position:sticky;top:0', false);
        $file = $batch->files()->first();
        $this->get(route('customer.concert-review.video', [$event, $file->uuid]))->assertOk();
        $this->getJson(route('customer.concert-review.playback', [$event, $file->uuid]))->assertOk()
            ->assertJsonPath('data.format', 'progressive')->assertJsonPath('data.url', route('customer.concert-review.video', [$event, $file->uuid]));
        $this->get(route('customer.concert-review.download', [$event, $file->uuid]))->assertForbidden();
        $this->get(route('customer.concert-review.download', [$event, (string) Str::uuid()]))->assertNotFound();
        $this->actingAs($outsider)->get(route('customer.concert-review.download', [$event, $file->uuid]))->assertForbidden();
        $this->getJson(route('customer.concert-review.playback', [$event, $file->uuid]))->assertForbidden();
        $this->actingAs($director);
        $this->get(route('concerts.show', $concert))->assertNotFound();
        $this->post(route('customer.concert-review.feedback', $event), $payload + ['feedback' => 'Opening.mp4 at 00:12: correct the title.'])->assertSessionHasNoErrors();
        $this->post($releaseUrl, $payload)->assertConflict();
        $payload['revision'] = 1;
        $this->post($releaseUrl, $payload)->assertUnprocessable();
        $taskUrl = route('admin.concert-tracker.tasks.show', [$event, 'director_corrections']);
        $this->actingAs($admin)->get($taskUrl)->assertOk()->assertSee('Opening.mp4 at 00:12')->assertSee('Tracker task controls');
        $this->patch(route('admin.concert-tracker.corrections.update', $event), $payload + ['corrections_complete' => true, 'corrections_uploaded' => true])
            ->assertRedirect(route('admin.concert-tracker.tasks.show', [$event, 'director_corrections', 'email' => 1]));
        $this->get($taskUrl.'?email=1')->assertOk()->assertSee('OPEN UPDATED CONCERT & RELEASE')->assertSee($reviewUrl);
        $this->assertSame('in_progress', app(ConcertTracker::class)->detail($event->fresh(), 'director_corrections')['status']['key']);
        $this->assertSame('Corrections', app(ConcertTracker::class)->detail($event->fresh(), 'director_corrections')['status']['label']);
        $this->assertSame('overdue', app(ConcertTracker::class)->detail($event->fresh(), 'director_corrections')['status']['tone']);
        $emailUrl = route('admin.concert-tracker.tasks.email.send', [$event, 'director_corrections']);
        $this->post($emailUrl, ['recipient_email' => $director->email, 'email_subject' => 'Your corrections are ready', 'email_body' => '**Title fixed** at 00:12.'])->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame('Your corrections are ready', $delivery->subject);
        $this->assertSame('**Title fixed** at 00:12.', $delivery->body);
        $this->assertSame('complete', app(ConcertTracker::class)->detail($event->fresh(), 'director_corrections')['status']['key']);
        $this->assertSame('Completed', app(ConcertTracker::class)->detail($event->fresh(), 'director_corrections')['status']['label']);
        $this->post($emailUrl, ['recipient_email' => $director->email])->assertSessionHasErrors('email');
        $this->actingAs($director)->post($releaseUrl, $payload)->assertSessionHasNoErrors();
        $concert->refresh();
        $this->assertTrue($concert->isPubliclyAvailable());
        $this->assertSame($director->id, $concert->approved_by_user_id);
        $this->assertTrue($concert->requiresPassword());
        $this->get($reviewUrl)->assertOk()->assertDontSee('Access Code:');
        $this->get(route('customer.concert-review.download', [$event, $file->uuid]))->assertOk()->assertDownload('Opening.mp4');
        $this->assertSame('complete', app(ConcertTracker::class)->detail($event->fresh(), 'final_release')['status']['key']);
        $this->actingAs($outsider)->get(route('concerts.show', $concert))->assertOk()->assertDontSee('<video', false);
        $this->get(route('concerts.media.stream', [$concert, $file->asset]))->assertForbidden();
        $this->assertSame(1, $concert->mediaCollections()->where('status', 'published')->count());
    }

    public function test_approval_link_email_accepts_one_off_edits_and_preserves_the_template(): void
    {
        [$admin, $director, $event] = $this->fixture(false);
        $data = app(ConcertTracker::class)->detail($event, 'approval_link_email');
        $this->assertStringContainsString('Open your Studio Hub, then watch every item.', $data['renderedTemplate']['body']);
        $this->assertStringNotContainsString('Sign in to your studio owner/director account', $data['renderedTemplate']['body']);
        $original = $data['template']->only('subject', 'body');
        $this->actingAs($admin)->get(route('admin.concert-tracker.tasks.show', [$event, 'approval_link_email']))
            ->assertOk()->assertSee('data-email-send-editor', false);
        $this->post(route('admin.concert-tracker.tasks.email.send', [$event, 'approval_link_email']), [
            'recipient_email' => $director->email, 'email_subject' => 'Ready for your review',
            'email_body' => 'Please review **both items** using your account.',
        ])->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame('Ready for your review', $delivery->subject);
        $this->assertStringStartsWith('Please review **both items** using your account.', $delivery->body);
        $this->assertStringContainsString('Events ready for review and release', $delivery->body);
        $this->assertStringContainsString(route('customer.concert-review.show', $event), $delivery->body);
        $this->assertSame($original, $data['template']->fresh()->only('subject', 'body'));
    }

    public function test_new_feedback_invalidates_pending_correction_email_and_office_contacts_cannot_release(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture();
        $reviews = app(ConcertDirectorReviews::class);
        $input = ['revision' => 0, 'batch_uuid' => $batch->uuid, 'feedback' => 'Fix first title'];
        $reviews->feedback($event, $director, $input);
        $input['revision'] = 1;
        $reviews->checks($event, $admin, $input + ['corrections_complete' => true, 'corrections_uploaded' => true]);
        $this->actingAs($admin)->post(route('admin.concert-tracker.tasks.email.send', [$event, 'director_corrections']), ['recipient_email' => $director->email])->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $reviews->feedback($event, $director, $input + []);
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('cancelled', $delivery->fresh()->status);
        $this->assertNull(ConcertDirectorReview::first()->corrections_completed_at);
        Mail::assertNothingSent();
        StudioAccountAccess::where('user_id', $director->id)->update(['role' => 'office_contact']);
        $this->actingAs($director)->get(route('customer.concert-review.show', $event))->assertForbidden();
        $this->assertFalse($concert->fresh()->isPubliclyAvailable());
    }

    public function test_photo_release_requires_upload_completion_and_announces_to_customers_and_studio_once(): void
    {
        [$admin, $director, $event, $concert] = $this->fixture();
        $this->travelTo(now()->setDate(2026, 10, 10)->startOfDay());
        $event->concertBookingItem->update(['event_date' => '2026-10-12', 'finishes_at' => '21:00']);
        $status = app(ConcertTracker::class)->detail($event->fresh(), 'photo_release')['status'];
        $this->assertSame('2026-10-14 21:00', $status['dueDate']->format('Y-m-d H:i'));
        $this->assertSame('Pending', $status['label']);
        $album = MediaCollection::create(['concert_id' => $concert->id, 'name' => 'Concert photos', 'media_type' => 'photo',
            'catalogue_mode' => 'managed', 'status' => 'draft', 'visibility' => 'private', 'storage_disk' => 'local', 'storage_prefix' => 'photos/']);
        MediaAsset::create(['media_collection_id' => $album->id, 'media_type' => 'photo', 'storage_disk' => 'local', 'storage_key' => 'photo.jpg', 'status' => 'available', 'is_visible' => true]);
        $group = app(ConcertPhotoReleases::class)->create($admin, ['name' => 'Studio photos', 'collection_uuids' => [$album->uuid]]);
        $release = route('admin.concert-photo-releases.release', $group);
        $page = route('admin.concert-tracker.tasks.show', [$event, 'photo_release']);
        $this->actingAs($admin)->get($page)->assertOk()->assertSee('Gallery cannot be released yet')
            ->assertSee('Not ready to release')->assertSee('all required photo roles must finish uploading');
        $this->from($page)->post($release)->assertRedirect($page)->assertSessionHasErrors('release');
        $this->mock(ConcertPhotoUploadStatus::class)->shouldReceive('forEvent')->andReturn(['key' => 'complete', 'label' => 'Complete', 'detail' => '', 'sourceUrl' => null, 'completedAt' => now(), 'photoRoles' => []]);
        $status = app(ConcertTracker::class)->detail($event->fresh(), 'photo_release')['status'];
        $this->assertSame('Ready to release', $status['label']);
        $this->assertSame('overdue', $status['tone']);
        $this->post($release)->assertRedirect(route('admin.concert-photo-releases.email', $group));
        $this->assertSame('complete', app(ConcertTracker::class)->detail($event->fresh(), 'photo_release')['status']['key']);
        $registered = User::factory()->customer()->create();
        $unregistered = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $registered->id, 'studio_id' => $event->studio_id, 'access_verified_at' => now()]);
        $url = route('admin.concert-photo-releases.email', $group);
        $this->get($url)->assertOk()->assertSee($registered->email)->assertSee('VIEW GALLERY')
            ->assertViewHas('recipients', fn ($recipients) => $recipients->pluck('id')->all() === [$registered->id]);
        $send = route('admin.concert-photo-releases.email.send', $group);
        $templateBefore = app(ConcertTracker::class)->detail($event, 'photo_release')['template']->body;
        $this->post($send, ['confirm_send' => true, 'email_subject' => 'Enjoy your photos', 'email_body' => 'Hi everyone, **your gallery is ready.**'])->assertSessionHasNoErrors();
        $this->post($send, ['confirm_send' => true])->assertSessionHasNoErrors();
        $deliveries = ConcertTrackerEmailDelivery::where('photo_release_group_id', $group->id)->get();
        $this->assertCount(2, $deliveries);
        $customerDelivery = $deliveries->firstWhere('recipient_email', $registered->email);
        $this->assertSame('Enjoy your photos', $customerDelivery->subject);
        $this->assertSame('Hi everyone, **your gallery is ready.**', $customerDelivery->body);
        $this->assertSame($templateBefore, app(ConcertTracker::class)->detail($event, 'photo_release')['template']->body);
        $this->assertTrue($deliveries->contains('recipient_email', $director->email));
        $this->assertFalse($deliveries->contains('recipient_email', $unregistered->email));
        (new SendConcertTrackerEmail($customerDelivery->id))->handle();
        $this->post($send, ['confirm_send' => true])->assertSessionHasNoErrors();
        $this->assertSame(2, ConcertTrackerEmailDelivery::where('photo_release_group_id', $group->id)->count());
        $this->actingAs($registered)->post($send, ['confirm_send' => true])->assertForbidden();
    }

    public function test_approval_email_shows_missing_requirements_and_stale_sends_return_validation(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture(false);
        $batch->update(['completed_at' => null]);
        $page = route('admin.concert-tracker.tasks.show', [$event, 'approval_link_email']);
        $send = route('admin.concert-tracker.tasks.email.send', [$event, 'approval_link_email']);
        $this->actingAs($admin)->get($page)->assertOk()->assertSee('Not ready to send')
            ->assertSee('The uploader has not confirmed Finished Uploading.')
            ->assertDontSee('action="'.$send.'"', false);
        $this->from($page)->post($send, ['recipient_email' => $director->email])
            ->assertRedirect($page)->assertSessionHasErrors('email');
        $this->assertSame(0, ConcertTrackerEmailDelivery::count());
        Mail::assertNothingSent();
    }

    public function test_incomplete_corrected_upload_explains_why_release_and_confirmation_are_blocked(): void
    {
        [$admin, , $event, , $batch] = $this->fixture();
        ConcertDirectorReview::create(['scheduling_event_id' => $event->id, 'revision' => 1]);
        $batch->update(['completed_at' => null]);
        $this->actingAs($admin)->get(route('admin.concert-tracker.tasks.show', [$event, 'director_corrections']))
            ->assertOk()->assertSee('Corrections cannot be confirmed as uploaded yet')
            ->assertSee('The uploader has not confirmed Finished Uploading.');
        $this->get(route('admin.concert-tracker.tasks.show', [$event, 'final_release']))
            ->assertOk()->assertSee('Director release is not available yet')->assertSee('Director corrections are outstanding');
    }

    public function test_release_without_feedback_marks_corrections_not_required(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture();
        app(ConcertDirectorReviews::class)->release($event, $director, ['revision' => 0, 'batch_uuid' => $batch->uuid]);
        $status = app(ConcertTracker::class)->detail($event->fresh(), 'director_corrections')['status'];
        $this->assertSame('No corrections', $status['label']);
        $this->assertSame('not_required', $status['tone']);
    }

    public function test_video_upload_deadline_uses_each_event_with_standard_warning_colours(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture();
        $event->update(['event_date' => '2026-10-01']);
        $batch->update(['completed_at' => null]);
        // The booking item may be on another date: the deadline follows this event.
        $this->travelTo(now()->setDate(2026, 10, 7)->startOfDay());
        $status = app(ConcertTracker::class)->detail($event->fresh(), 'video_uploaded')['status'];
        $this->assertSame('2026-10-11', $status['dueDate']->toDateString());
        $this->assertSame('ready', $status['tone']);
        $this->travelTo(now()->setDate(2026, 10, 8)->startOfDay());
        $this->assertSame('near-due', app(ConcertTracker::class)->detail($event->fresh(), 'video_uploaded')['status']['tone']);
        $this->travelTo(now()->setDate(2026, 10, 12)->startOfDay());
        $this->assertSame('overdue', app(ConcertTracker::class)->detail($event->fresh(), 'video_uploaded')['status']['tone']);
        $batch->update(['completed_at' => now()]);
        $status = app(ConcertTracker::class)->detail($event->fresh(), 'video_uploaded')['status'];
        $this->assertSame('complete', $status['tone']);
        $this->assertNull($status['dueDate']);
    }

    public function test_hub_separates_review_action_from_released_video_and_hides_it_until_ready(): void
    {
        [$staff, $director, $event, $concert, $batch] = $this->fixture();
        $year = $event->event_date->year;
        $trackerCode = fn () => app(ConcertTracker::class)->page('date', $year, 'completion')['releaseLogins'][$event->id]['final_release'];
        $this->assertNull($trackerCode());
        $hubUrl = route('customer.studio-communications.index', $event->studio);
        $reviewUrl = route('customer.concert-review.show', $event);
        $videoUrl = route('concerts.show', $concert);
        $card = fn () => app(StudioCommunicationHistory::class)->forUser($director, $event->studio)['hub']['events']->first();
        $batch->update(['completed_at' => null]);
        $waiting = $card();
        $this->assertNull($waiting['videoReview']['url']);
        $this->assertSame('Not ready', $waiting['videoReview']['status']);
        $this->assertStringContainsString('Not yet ready for review.', $waiting['production']->firstWhere('label', 'Concert video released')['detail']);
        $this->assertNull($waiting['checklist']->firstWhere('key', 'video_review'));
        $this->assertNull($waiting['production']->firstWhere('label', 'Concert video released')['url']);
        $this->assertNull($waiting['production']->firstWhere('label', 'Concert video released')['loginCode']);
        $this->actingAs($director)->get($hubUrl)->assertOk()
            ->assertSeeInOrder(['Your actions', 'Review &amp; release concert video', 'DancePro progress', 'Concert video released'], false)
            ->assertSee('aria-disabled="true"', false)->assertDontSee('href="'.$reviewUrl.'"', false);

        $batch->update(['completed_at' => now()]);
        $ready = $card();
        $this->assertSame($reviewUrl, $ready['videoReview']['url']);
        $this->assertSame('Ready for review', $ready['videoReview']['status']);
        $this->assertStringContainsString('Ready for your studio owner or director', $ready['production']->firstWhere('label', 'Concert video released')['detail']);
        $this->assertFalse($ready['checklist']->firstWhere('key', 'video_review')['complete']);
        $this->get($hubUrl)->assertOk()->assertSee('href="'.$reviewUrl.'"', false)->assertDontSee('href="'.$videoUrl.'"', false);

        $this->post(route('customer.concert-review.release', $event), ['revision' => 0, 'batch_uuid' => $batch->uuid, 'confirm_release' => true])
            ->assertSessionHasNoErrors();
        $released = $card();
        $this->assertTrue($released['videoReview']['complete']);
        $this->assertNull($released['videoReview']['url']);
        $this->assertTrue($released['checklist']->firstWhere('key', 'video_review')['complete']);
        $milestone = $released['production']->firstWhere('label', 'Concert video released');
        $this->assertSame('complete', $milestone['status']);
        $this->assertStringContainsString('Your concert video is available.', $milestone['detail']);
        $this->assertSame($videoUrl, $milestone['url']);
        $this->assertNotEmpty($milestone['loginCode']['value']);
        $videoCode = $trackerCode()['value'];
        $this->assertNotEmpty($videoCode);
        $response = $this->actingAs($staff)->get(route('admin.concert-tracker.index', ['year' => $year, 'phase' => 'completion']))->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $code = (new \DOMXPath($doc))->query('//td[@data-task-key="final_release"]//span[@class="tracker-access-code"]')->item(0);
        $this->assertNotNull($code);
        $this->assertStringContainsString($videoCode, $code->textContent);
        $this->actingAs($director);
        $this->get($hubUrl)->assertOk()->assertSee('href="'.$videoUrl.'"', false)
            ->assertSee($videoCode);

        // Reopening the upload must withdraw the old release link and code.
        ConcertVideoBatch::create(['scheduling_event_id' => $event->id, 'created_by_user_id' => $director->id, 'manifest_hash' => str_repeat('b', 64)]);
        $reopened = $card();
        $this->assertNull($trackerCode());
        $this->assertNull($reopened['videoReview']['url']);
        $this->assertFalse($reopened['videoReview']['complete']);
        $this->assertNull($reopened['production']->firstWhere('label', 'Concert video released')['loginCode']);
        $this->get($hubUrl)->assertOk()->assertDontSee('href="'.$videoUrl.'"', false)->assertDontSee($videoCode);
    }

    public function test_hub_review_waits_for_corrections_and_respects_director_permissions_and_booked_services(): void
    {
        [$admin, $director, $event, , $batch] = $this->fixture();
        $hub = fn () => app(StudioCommunicationHistory::class)->forUser($director, $event->studio)['hub']['events']->first();
        $reviews = app(ConcertDirectorReviews::class);
        $reviews->feedback($event, $director, ['revision' => 0, 'batch_uuid' => $batch->uuid, 'feedback' => 'Correct the title.']);
        $this->assertNull($hub()['videoReview']['url']);
        $this->assertStringContainsString('corrections', $hub()['videoReview']['instruction']);
        $this->assertStringContainsString('preparing the requested corrections', $hub()['production']->firstWhere('label', 'Concert video released')['detail']);
        $reviews->checks($event, $admin, ['revision' => 1, 'batch_uuid' => $batch->uuid, 'corrections_complete' => true, 'corrections_uploaded' => true]);
        $this->assertNull($hub()['videoReview']['url']);
        $this->actingAs($admin)->post(route('admin.concert-tracker.tasks.email.send', [$event, 'director_corrections']), ['recipient_email' => $director->email])->assertSessionHasNoErrors();
        (new SendConcertTrackerEmail(ConcertTrackerEmailDelivery::latest('id')->firstOrFail()->id))->handle();
        $this->assertNotNull($hub()['videoReview']['url']);
        StudioAccountAccess::where('user_id', $director->id)->update(['role' => 'office_contact']);
        $this->assertNull($hub()['videoReview']['url']);
        $this->assertStringContainsString('owner or director', $hub()['videoReview']['instruction']);
        $event->concertBookingItem->booking->update(['wants_concert_videography' => false]);
        $this->assertNull($hub()['videoReview']);
        $this->assertNull($hub()['production']->firstWhere('label', 'Concert video released'));
    }

    public function test_approval_email_groups_ready_unsent_events_and_completes_each_event_once(): void
    {
        [$admin, $director, $first] = $this->fixture(false);
        $first->update(['name' => 'Junior concert']);
        [$second, $secondBatch] = $this->eventForStudio($first->studio_id, 'Senior concert');
        [$waiting, $waitingBatch] = $this->eventForStudio($first->studio_id, 'Waiting concert');
        $waitingBatch->update(['completed_at' => null]);
        [$cancelled] = $this->eventForStudio($first->studio_id, 'Cancelled concert');
        $cancelled->update(['cancelled_at' => now()]);
        [$emailed] = $this->eventForStudio($first->studio_id, 'Already emailed concert');
        $sentTask = app(ConcertTracker::class)->detail($emailed, 'approval_link_email')['task'];
        ConcertTrackerEmailDelivery::create(['scheduling_event_id' => $emailed->id, 'concert_tracker_task_id' => $sentTask->id,
            'concert_tracker_email_template_id' => app(ConcertTracker::class)->detail($emailed, 'approval_link_email')['template']->id,
            'recipient_email' => $director->email, 'subject' => 'Previous link', 'body' => 'Previous link', 'status' => 'sent', 'sent_at' => now()]);
        $this->fixture(false); // Another studio must not enter the ready list.
        $page = route('admin.concert-tracker.tasks.show', [$first, 'approval_link_email']);
        $data = app(ConcertTracker::class)->detail($first, 'approval_link_email');
        $this->assertSame([$first->id, $second->id], $data['approvalGroup']['events']->pluck('id')->all());
        $this->actingAs($admin)->get($page)->assertOk()->assertSee('2 events ready')->assertSee('Junior concert')->assertSee('Senior concert')
            ->assertDontSee('Waiting concert')->assertDontSee('Already emailed concert')->assertDontSee('Cancelled concert');
        $payload = ['recipient_email' => $director->email, 'approval_context_hash' => $data['approvalGroup']['fingerprint'],
            'email_subject' => 'Your concerts are ready', 'email_body' => 'Please check your concerts.', 'video_access_code' => 'STUDIO-26'];
        $this->post(route('admin.concert-tracker.tasks.email.send', [$first, 'approval_link_email']), $payload)->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $this->assertSame([$first->id, $second->id], $delivery->workflow_context['event_ids']);
        $firstGroup = $first->concertBookingItem->concert->fresh()->codeGroup;
        $this->assertTrue($firstGroup->matches('STUDIO-26'));
        $this->assertSame($firstGroup->id, $second->concertBookingItem->concert->fresh()->concert_code_group_id);
        $this->assertNull($firstGroup->released_at);
        $this->assertStringNotContainsString('STUDIO-26', $delivery->body);
        foreach ([$first, $second] as $event) {
            $this->assertStringContainsString($event->name, $delivery->body);
            $this->assertStringContainsString($event->event_date->format('l j F Y'), $delivery->body);
            $this->assertStringContainsString(route('customer.concert-review.show', $event), $delivery->body);
        }
        $this->post(route('admin.concert-tracker.tasks.email.send', [$second, 'approval_link_email']), ['recipient_email' => $director->email])->assertSessionHasErrors('email');
        (new SendConcertTrackerEmail($delivery->id))->handle();
        (new SendConcertTrackerEmail($delivery->id))->handle();
        Mail::assertSent(ConcertTrackerMessage::class, 1);
        foreach ([$first, $second] as $event) {
            $detail = app(ConcertTracker::class)->detail($event, 'approval_link_email');
            $this->assertSame('complete', $detail['task']->status);
            $this->assertSame($delivery->id, $detail['task']->deliveries->first()->id);
        }
        $this->assertFalse(ConcertTrackerTask::where('scope_id', $waiting->id)->where('task_key', 'approval_link_email')->where('status', 'complete')->exists());
        $waitingBatch->update(['completed_at' => now()]);
        $next = app(ConcertTracker::class)->detail($first, 'approval_link_email');
        $this->assertSame([$waiting->id], $next['approvalGroup']['events']->pluck('id')->all());
        $this->post(route('admin.concert-tracker.tasks.email.send', [$first, 'approval_link_email']), ['recipient_email' => $director->email,
            'approval_context_hash' => $next['approvalGroup']['fingerprint']])->assertSessionHasNoErrors();
        $later = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $this->assertSame([$waiting->id], $later->workflow_context['event_ids']);
        $this->assertStringNotContainsString('Junior concert', $later->body);
        $this->assertStringNotContainsString('Senior concert', $later->body);
    }

    public function test_ready_email_list_conflicts_and_changed_grouped_uploads_cancel_delivery(): void
    {
        [$admin, $director, $first] = $this->fixture(false);
        [$second, $batch] = $this->eventForStudio($first->studio_id, 'Senior concert');
        $data = app(ConcertTracker::class)->detail($first, 'approval_link_email');
        $send = route('admin.concert-tracker.tasks.email.send', [$first, 'approval_link_email']);
        $batch->update(['completed_at' => null]);
        $this->actingAs($admin)->post($send, ['recipient_email' => $director->email,
            'approval_context_hash' => $data['approvalGroup']['fingerprint']])->assertConflict();
        $this->assertSame(0, ConcertTrackerEmailDelivery::count());
        $batch->update(['completed_at' => now()]);
        $this->post($send, ['recipient_email' => $director->email, 'scheduled_at' => now()->addHour()->toDateTimeString()])->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $this->travel(2)->hours();
        $batch->update(['completed_at' => null]);
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('cancelled', $delivery->fresh()->status);
        Mail::assertNothingSent();
        $this->assertNotSame('complete', app(ConcertTracker::class)->detail($first, 'approval_link_email')['task']->status);
        $this->assertNotSame('complete', app(ConcertTracker::class)->detail($second, 'approval_link_email')['task']->status);
        $batch->update(['completed_at' => now()]);
        $this->assertCount(2, app(ConcertTracker::class)->detail($first, 'approval_link_email')['approvalGroup']['events']);
    }

    public function test_initial_email_must_be_sent_before_studio_review_or_release(): void
    {
        [$admin, $director, $event, , $batch] = $this->fixture(false);
        $reviews = app(ConcertDirectorReviews::class);
        $this->assertTrue($reviews->page($event)['uploads']['ready']);
        $this->assertFalse($reviews->page($event)['canRelease']);
        $this->actingAs($director)->get(route('customer.concert-review.show', $event))->assertOk()->assertDontSee('Concert playlist');
        $file = $batch->files()->first();
        $this->get(route('customer.concert-review.video', [$event, $file->uuid]))->assertNotFound();
        $this->get(route('customer.concert-review.download', [$event, $file->uuid]))->assertNotFound();
        $payload = ['revision' => 0, 'batch_uuid' => $batch->uuid, 'confirm_release' => true];
        $this->post(route('customer.concert-review.release', $event), $payload)->assertUnprocessable();
        $this->post(route('customer.concert-review.feedback', $event), $payload + ['feedback' => 'Test'])->assertUnprocessable();
        $this->actingAs($admin)->post(route('admin.concert-tracker.tasks.email.send', [$event, 'approval_link_email']),
            ['recipient_email' => $director->email])->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $this->assertFalse($reviews->page($event)['canRelease']);
        $delivery->update(['status' => 'failed']);
        $this->assertFalse($reviews->page($event)['canRelease']);
        $delivery->update(['status' => 'queued']);
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertTrue($reviews->page($event)['canRelease']);
        $this->actingAs($director)->get(route('customer.concert-review.show', $event))->assertOk()->assertSee('Concert playlist');
    }

    public function test_current_studio_programme_is_available_in_private_review_and_customer_delivery(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture(false);
        $concert->update(['program_url' => 'https://old-system.example/programme.pdf', 'name' => 'Old studio heading']);
        $event->concertBookingItem->update(['title' => 'Junior Concert']);
        $path = 'studio-event-files/'.$event->uuid.'/programme/current.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 current programme');
        $file = StudioEventFile::create(['scheduling_event_id' => $event->id,
            'kind' => 'programme', 'is_current' => true, 'status' => 'received', 'disk' => 'local', 'storage_key' => $path,
            'original_name' => 'Concert programme.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 26,
            'uploaded_by_user_id' => $director->id, 'uploaded_at' => now()]);
        $url = route('concerts.program', $concert);
        $reviewProgramme = route('customer.concert-review.programme', $event);
        $this->assertSame($url, $concert->fresh()->programForDisplay());
        $this->actingAs($director)->get($url)->assertForbidden();
        $this->get($reviewProgramme)->assertNotFound();
        $this->actingAs($admin)->post(route('admin.concert-tracker.tasks.email.send', [$event, 'approval_link_email']),
            ['recipient_email' => $director->email])->assertSessionHasNoErrors();
        (new SendConcertTrackerEmail(ConcertTrackerEmailDelivery::latest('id')->value('id')))->handle();
        $this->actingAs($director)->get(route('customer.concert-review.show', $event))->assertOk()->assertSee($reviewProgramme)->assertSee('Junior Concert');
        $this->get($reviewProgramme)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertStreamedContent('%PDF-1.4 current programme');
        $this->actingAs(User::factory()->customer()->create())->get($url)->assertForbidden();
        app(ConcertDirectorReviews::class)->release($event, $director, ['revision' => 0, 'batch_uuid' => $batch->uuid]);
        $this->get($url)->assertForbidden();
        $this->withSession(['concert_access.'.$concert->uuid => true])->get(route('concerts.show', $concert))->assertOk()->assertSee($url)->assertSee('Junior Concert')->assertDontSee('old-system.example');
        $this->get($url)->assertOk()->assertStreamedContent('%PDF-1.4 current programme');
        $file->update(['is_current' => false, 'status' => 'superseded']);
        $replacementPath = 'studio-event-files/'.$event->uuid.'/programme/replacement.pdf';
        Storage::disk('local')->put($replacementPath, '%PDF-1.4 replaced programme');
        $replacement = $file->replicate();
        $replacement->uuid = (string) Str::uuid();
        $replacement->fill(['storage_key' => $replacementPath, 'is_current' => true, 'status' => 'received'])->save();
        $this->get($url)->assertOk()->assertStreamedContent('%PDF-1.4 replaced programme');
        $replacement->update(['storage_key' => 'other-event/private.pdf']);
        Storage::disk('local')->put('other-event/private.pdf', 'private unrelated file');
        $this->get($url)->assertNotFound();
    }

    public function test_prepared_programme_source_is_used_without_copying_to_legacy_concert_storage(): void
    {
        [, $director, $event, $concert] = $this->fixture();
        $programme = Programme::create(['scheduling_event_id' => $event->id]);
        $path = 'programme-sources/'.$programme->uuid.'/final.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 prepared programme');
        $source = ProgrammeSource::create(['programme_id' => $programme->id,
            'disk' => 'local', 'path' => $path, 'name' => 'Final programme.pdf', 'created_by_user_id' => $director->id]);
        $programme->update(['programme_source_id' => $source->id]);
        $this->assertSame(route('concerts.program', $concert), $concert->programForDisplay());
        $this->actingAs($director)->get(route('customer.concert-review.programme', $event))->assertOk()->assertStreamedContent('%PDF-1.4 prepared programme');
        $this->assertNull($concert->fresh()->program_storage_key);
    }

    public function test_released_concerts_are_automatically_added_to_linked_studio_hub_accounts(): void
    {
        [, $director, $event, $concert, $batch] = $this->fixture();
        $office = User::factory()->customer()->create();
        $officeAccess = StudioAccountAccess::create(['studio_id' => $event->studio_id, 'user_id' => $office->id,
            'email' => $office->email, 'role' => 'office', 'status' => 'active', 'activated_at' => now()]);
        $ordinaryCustomer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $ordinaryCustomer->id,
            'studio_id' => $event->studio_id, 'access_verified_at' => now()]);
        $access = app(CustomerConcertAccess::class);
        $this->assertFalse($access->allows($director, $concert));
        $this->assertDatabaseMissing('concert_access_grants', ['source' => 'studio_hub']);
        app(ConcertDirectorReviews::class)->release($event, $director, ['revision' => 0, 'batch_uuid' => $batch->uuid]);
        foreach ([$director, $office] as $user) {
            $this->actingAs($user)->get(route('customer.media.index', ['tab' => 'gallery']))->assertOk()->assertSee($concert->name);
            $this->assertTrue($access->allows($user, $concert->fresh()));
            $this->get(route('concerts.show', $concert))->assertOk()->assertSee('Watch the performance')->assertDontSee('Unlock concert');
            $this->assertSame(1, ConcertAccessGrant::where('user_id', $user->id)
                ->where('concert_id', $concert->id)->where('source', 'studio_hub')->count());
        }
        $this->assertFalse($access->allows($ordinaryCustomer, $concert->fresh()));
        $this->actingAs($ordinaryCustomer)->get(route('concerts.show', $concert))->assertOk()->assertDontSee('Watch the performance');
        $this->post(route('customer.media.concerts.store'), ['year' => $concert->event_date->year, 'concert_code' => $concert->fresh()->codeGroup->code_encrypted])->assertSessionHasNoErrors();
        $this->assertTrue($access->allows($ordinaryCustomer, $concert->fresh()));
        $familyMember = User::factory()->customer()->create();
        $family = CustomerFamily::create(['manager_user_id' => $director->id]);
        $family->members()->create(['user_id' => $familyMember->id, 'first_name' => 'Family member',
            'status' => 'active', 'can_view_media' => true, 'accepted_at' => now()]);
        $this->assertFalse($access->allows($familyMember, $concert->fresh()));
        $officeAccess->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->assertFalse($access->allows($office, $concert->fresh()));
        $event->update(['cancelled_at' => now()]);
        $this->assertFalse($access->allows($director, $concert->fresh()));
        $event->update(['cancelled_at' => null]);
        $this->actingAs($director)->get(route('customer.concert-review.show', $event))->assertOk()->assertDontSee('Family sharing settings');
        $grant = ConcertAccessGrant::where('user_id', $director->id)->where('source', 'studio_hub')->firstOrFail();
        $grant->update(['status' => 'revoked', 'revoked_at' => now()]);
        $this->assertFalse($access->allows($director, $concert->fresh()));
        $this->assertSame(2, ConcertAccessGrant::where('source', 'studio_hub')->count());
    }

    public function test_family_handover_waits_for_every_event_in_the_sent_group_and_is_sent_once(): void
    {
        [$admin, $director, $junior, $juniorConcert, $juniorBatch] = $this->fixture(false);
        [$senior, $seniorBatch] = $this->eventForStudio($junior->studio_id, 'Senior concert');
        $junior->concertBookingItem->update(['title' => 'Junior concert']);
        $senior->concertBookingItem->update(['title' => 'Senior concert']);
        [$waiting] = $this->eventForStudio($junior->studio_id, 'Not in this group');
        $waiting->concertBookingItem->concert->update(['studio_id' => $junior->studio_id]);
        ConcertVideoBatch::where('scheduling_event_id', $waiting->id)->update(['completed_at' => null]);
        $junior->studio->forceFill(['family_sharing_enabled' => true, 'family_downloads_enabled' => true, 'code' => 'PHOTO-FAMILY'])->save();
        $this->actingAs($admin)->post(route('admin.concert-tracker.tasks.email.send', [$junior, 'approval_link_email']),
            ['recipient_email' => $director->email])->assertSessionHasNoErrors();
        $approval = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        $this->assertSame([$junior->id, $senior->id], $approval->workflow_context['event_ids']);
        $this->assertSame($juniorConcert->fresh()->concert_code_group_id, $senior->concertBookingItem->concert->fresh()->concert_code_group_id);
        $this->assertSame(8, strlen($juniorConcert->fresh()->codeGroup->code_encrypted));
        (new SendConcertTrackerEmail($approval->id))->handle();
        $reviews = app(ConcertDirectorReviews::class);
        $reviews->release($junior->fresh(), $director, ['revision' => 0, 'batch_uuid' => $juniorBatch->uuid]);
        $this->assertDatabaseCount('concert_tracker_email_deliveries', 1);
        Queue::assertNotPushed(SendConcertFamilyHandover::class);
        $this->travel(2)->days();
        $reviews->release($senior->fresh(), $director, ['revision' => 0, 'batch_uuid' => $seniorBatch->uuid]);
        $handover = ConcertTrackerEmailDelivery::where('initial_approval_delivery_id', $approval->id)->sole();
        $this->assertSame('queued', $handover->status);
        $this->assertSame($director->email, $handover->recipient_email);
        $this->assertStringContainsString('Junior concert', $handover->body);
        $this->assertStringContainsString('Senior concert', $handover->body);
        $this->assertStringNotContainsString('Not in this group', $handover->body);
        foreach ([$juniorConcert->fresh(), $senior->concertBookingItem->concert->fresh()] as $concert) {
            $this->assertStringContainsString($concert->codeGroup->code_encrypted, $handover->body);
            $this->assertStringContainsString($concert->codeGroup->postedStreamEndsAt()->format('j F Y'), $handover->body);
            $this->assertStringContainsString($concert->codeGroup->postedDownloadEndsAt()->format('j F Y'), $handover->body);
            $this->assertStringContainsString(route('concerts.show', $concert), $handover->body);
        }
        foreach (['PHOTO-FAMILY', 'verify your email', 'My Media > My Gallery', 'Download all', 'not as one ZIP', '14 days', '30 days', 'three downloads', 'Concert photographs'] as $copy) {
            $this->assertStringContainsString($copy, $handover->body);
        }
        $this->assertStringNotContainsString('{{', $handover->body);
        $this->assertDoesNotMatchRegularExpression('/(?:Streaming ends|Downloads end):[^\n]*\d+:\d+/', $handover->body);
        $dateOnlyBody = $handover->body;
        $withTimes = preg_replace('/((?:Streaming ends|Downloads end): \d{1,2} [A-Za-z]+ \d{4})/', '$1, 3:20 pm AWST', $dateOnlyBody);
        $handover->update(['body' => $withTimes]);
        $migration = require database_path('migrations/2026_10_02_080000_buffer_automatic_concert_access_deadlines.php');
        $migration->up();
        $this->assertSame($dateOnlyBody, $handover->fresh()->body);
        $this->assertTrue(app(ConcertFamilyHandoverEmails::class)->deliveryCurrent($handover->fresh()));
        Queue::assertPushed(SendConcertFamilyHandover::class, 1);
        (new SendConcertFamilyHandover($handover->id))->handle();
        $this->assertSame('sent', $handover->fresh()->status);
        $handover->refresh()->update(['body' => $withTimes]);
        $migration->up();
        $this->assertSame($withTimes, $handover->fresh()->body);
        $this->assertTrue(app(StudioCommunicationHistory::class)->forUser($director, $junior->studio)['communications']->contains('uuid', $handover->uuid));
        $reviews->release($senior->fresh(), $director, ['revision' => 0, 'batch_uuid' => $seniorBatch->uuid]);
        (new SendConcertFamilyHandover($handover->id))->handle();
        $this->assertDatabaseCount('concert_tracker_email_deliveries', 2);
        Mail::assertSent(ConcertTrackerMessage::class, 2);
        $this->actingAs($admin)->post(route('admin.concert-tracker.deliveries.resend', $handover))->assertSessionHasErrors('delivery');
        $this->assertDatabaseCount('concert_tracker_email_deliveries', 2);
    }

    public function test_legacy_single_event_handover_obeys_family_policy_and_cancels_stale_codes(): void
    {
        [, $director, $event, $concert, $batch] = $this->fixture();
        $event->studio->forceFill(['family_sharing_enabled' => false])->save();
        $reviews = app(ConcertDirectorReviews::class);
        $reviews->release($event, $director, ['revision' => 0, 'batch_uuid' => $batch->uuid]);
        $handover = ConcertTrackerEmailDelivery::whereNotNull('initial_approval_delivery_id')->sole();
        $this->assertStringContainsString('Online family invitations are not enabled', $handover->body);
        $this->assertStringNotContainsString('three downloads', $handover->body);
        $concert->fresh()->codeGroup->increment('version');
        (new SendConcertFamilyHandover($handover->id))->handle();
        $this->assertSame('cancelled', $handover->fresh()->status);
        Mail::assertNothingSent();
        $reviews->release($event->fresh(), $director, ['revision' => 0, 'batch_uuid' => $batch->uuid]);
        $this->assertDatabaseCount('concert_tracker_email_deliveries', 2);
        $this->assertSame('queued', $handover->fresh()->status);
        (new SendConcertFamilyHandover($handover->id))->handle();
        $this->assertSame('sent', $handover->fresh()->status);
        Mail::assertSent(ConcertTrackerMessage::class, 1);
    }

    public function test_approval_page_warns_about_unsent_and_unpaid_invoices_for_every_included_booking(): void
    {
        [$admin, , $first] = $this->fixture(false);
        [$second] = $this->eventForStudio($first->studio_id, 'Second concert');
        $url = route('admin.concert-tracker.tasks.show', [$first, 'approval_link_email']);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Invoice warning before sending approval links')
            ->assertSee('Invoice has not been issued or sent.')->assertSee('Send email');
        $invoices = collect([$first, $second])->map(fn ($event) => StudioInvoice::create([
            'studio_id' => $first->studio_id, 'concert_booking_id' => $event->concertBookingItem->concert_booking_id,
            'active_booking_id' => $event->concertBookingItem->concert_booking_id, 'status' => 'issued',
            'bill_to' => [], 'lines' => [], 'total_cents' => 100000, 'gst_cents' => 9091, 'currency' => 'AUD',
            'source_hash' => str_repeat('a', 64), 'due_date' => today()->addDays(14), 'issued_at' => now(),
        ]));
        $this->get($url)->assertSee('Invoice email has not been sent.')->assertSee('$1,000.00 AUD outstanding.');
        $invoices->first()->update(['sent_at' => now()]);
        $payment = $invoices->first()->payments()->create(['idempotency_key' => (string) Str::uuid(), 'provider' => 'braintree',
            'status' => 'submitted', 'amount_cents' => 100000, 'currency' => 'AUD']);
        $this->get($url)->assertSee('payment is awaiting settlement');
        $payment->update(['status' => 'succeeded', 'paid_at' => now()]);
        $warnings = app(ConcertApprovalEmails::class)->page($first)['invoiceWarnings'];
        $this->assertCount(1, $warnings);
        $this->assertSame('Second concert', $warnings[0]['events']);
        $invoices->last()->update(['sent_at' => now()]);
        $invoices->last()->payments()->create(['idempotency_key' => (string) Str::uuid(), 'provider' => 'braintree',
            'status' => 'succeeded', 'paid_at' => now(), 'amount_cents' => 100000, 'currency' => 'AUD']);
        $this->get($url)->assertDontSee('Invoice warning before sending approval links')->assertSee('Send email');
    }

    private function eventForStudio(int $studioId, string $name): array
    {
        [, , $event, $concert, $batch] = $this->fixture(false);
        $event->update(['studio_id' => $studioId, 'name' => $name]);
        $concert->update(['studio_id' => $studioId]);

        return [$event->fresh(), $batch];
    }

    public function test_admin_concert_videos_follow_the_current_event_batch_and_studio_release(): void
    {
        [$admin, $director, $event, $concert, $batch] = $this->fixture();
        $event->concertBookingItem->update(['approval_status' => 'approved']);
        $video = $batch->files->first()->asset;
        $video->update(['display_name' => 'Opening', 'original_filename' => 'Opening.mp4', 'verified_at' => now()]);
        $old = Concert::factory()->create(['name' => 'Old catalogue']);
        $url = route('admin.concerts.edit', $concert);
        $update = route('admin.concerts.video', [$concert, $video]);
        $preview = route('admin.concerts.preview', [$concert, $video]);
        $changes = ['display_name' => 'Act one', 'sort_order' => 3];
        $this->actingAs($director)->get($url)->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->get(route('admin.concerts.playlist', $concert))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.concerts.index', ['upload' => 'complete']))
            ->assertOk()->assertSee('Review concert')->assertSee('1 uploaded')->assertDontSee('Old catalogue')->assertDontSee('Add concert');
        $this->get(route('admin.concerts.history'))->assertOk()->assertSee('Old catalogue')->assertDontSee('Review concert');
        $this->get($url)->assertOk()->assertSee('Opening.mp4')->assertDontSee('Upload media')->assertDontSee('Approved for release');
        $this->get($preview)->assertOk();
        $this->getJson($preview)->assertOk()->assertJsonPath('data.url', $preview);
        $this->get(route('admin.concerts.playlist', $concert))->assertOk()->assertSee('Opening')->assertDontSee('data-concert-download=', false);
        $this->get(route('admin.concerts.media.index', $concert))->assertForbidden();
        $this->postJson(route('admin.media-api.collections.store', $concert), ['name' => 'Manual', 'media_type' => 'video'])->assertForbidden();
        $this->get(route('admin.concerts.media.assets.confirm-delete', $video))->assertForbidden();
        $this->patch(route('admin.concerts.availability', $concert), ['available_from' => null, 'available_until' => null])->assertStatus(409);
        $this->put(route('admin.concerts.update', $concert), ['status' => 'published'])->assertForbidden();
        $this->patchJson(route('admin.media-api.assets.update', $video), ['is_visible' => true])->assertForbidden();
        $this->patch($update, $changes + ['is_visible' => true])->assertStatus(409);
        $this->patch($update, $changes)->assertRedirect();
        $this->assertSame('Act one', $video->refresh()->display_name);
        $this->assertSame(3, $video->sort_order);
        $this->assertFalse($video->is_visible);
        $this->assertFalse($concert->refresh()->isPubliclyAvailable());

        $this->actingAs($director)->post(route('customer.concert-review.release', $event),
            ['revision' => 0, 'batch_uuid' => $batch->uuid, 'confirm_release' => true])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Released by studio');
        $this->patch($update, $changes + ['is_visible' => false])->assertRedirect();
        $this->assertFalse($video->refresh()->is_visible);
        $this->get(route('admin.concerts.playlist', $concert))->assertOk()->assertDontSee('Act one');
        $this->patch($update, $changes + ['is_visible' => true])->assertRedirect();
        $this->assertTrue($video->refresh()->is_visible);
        $this->patch(route('admin.concerts.availability', $concert), ['available_from' => null, 'available_until' => now()->subDays(8)->toDateTimeString()])->assertRedirect();
        $this->assertFalse($concert->refresh()->isPubliclyAvailable());

        ConcertVideoBatch::create(['scheduling_event_id' => $event->id, 'created_by_user_id' => $admin->id, 'manifest_hash' => str_repeat('b', 64)]);
        $this->get(route('admin.concerts.index', ['upload' => 'started']))->assertOk()->assertSee('Review concert');
        $this->get(route('admin.concerts.index', ['upload' => 'complete']))->assertOk()->assertDontSee('Review concert');
        $this->get($preview)->assertNotFound();
        $this->patch($update, $changes)->assertNotFound();
    }

    public function test_missing_concert_can_be_prepared_once_only_from_an_approved_event(): void
    {
        [$admin, $director, $event, $concert] = $this->fixture();
        $concert->update(['concert_booking_item_id' => null]);
        $item = $event->concertBookingItem;
        $url = route('admin.concerts.prepare', $item);
        $this->actingAs($director)->post($url)->assertForbidden();
        $this->actingAs($admin)->post($url)->assertSessionHasErrors('event');
        $item->update(['approval_status' => 'approved']);
        $this->get(route('admin.concerts.index', ['upload' => 'missing']))->assertOk()->assertSee('Prepare from event');
        $this->post($url)->assertSessionHasNoErrors();
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertSame(1, $item->concert()->count());
        $this->assertFalse($item->concert->isPubliclyAvailable());
        $this->assertSame('draft', $item->concert->status->value);
        $item->booking->update(['wants_concert_videography' => false]);
        $this->get(route('admin.concerts.index'))->assertOk()->assertDontSee('Review concert');
        $item->booking->update(['wants_concert_videography' => true]);
        $item->update(['item_type' => 'dress_rehearsal']);
        $this->get(route('admin.concerts.index'))->assertOk()->assertDontSee('Review concert');
        $this->get(route('admin.concerts.edit', $item->concert))->assertRedirect(route('admin.concert-photo-gallery.show', $event));
    }

    private function fixture(bool $emailed = true): array
    {
        Mail::fake();
        Queue::fake();
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $director = User::factory()->customer()->create();
        $studio = Studio::factory()->create(['contact_email' => $director->email]);
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $director->id, 'email' => $director->email, 'role' => 'owner', 'status' => 'active']);
        $event = SchedulingEvent::create(['studio_id' => $studio->id, 'name' => 'Review concert', 'event_type' => 'concert', 'event_date' => today()->addDays(10)]);
        $booking = ConcertBooking::create(['status' => 'approved', 'studio_name' => $studio->name, 'contact_name' => $director->name,
            'contact_email' => $director->email, 'contact_phone' => '0400000000', 'wants_concert_videography' => true, 'wants_concert_photography' => true]);
        $item = ConcertBookingItem::create(['concert_booking_id' => $booking->id, 'scheduling_event_id' => $event->id,
            'item_type' => 'concert', 'title' => $event->name, 'event_date' => $event->event_date, 'starts_at' => '18:00', 'finishes_at' => '20:00', 'venue_name' => 'Theatre', 'venue_address' => 'Street']);
        $concert = Concert::factory()->create(['studio_id' => $studio->id, 'concert_booking_item_id' => $item->id, 'event_date' => $event->event_date, 'status' => 'draft', 'requires_approval' => true, 'approved_at' => null, 'published_at' => null, 'available_until' => null]);
        $batch = ConcertVideoBatch::create(['scheduling_event_id' => $event->id, 'created_by_user_id' => $admin->id, 'manifest_hash' => str_repeat('a', 64), 'completed_at' => now(), 'completed_by_user_id' => $admin->id]);
        $album = MediaCollection::create(['concert_id' => $concert->id, 'name' => 'Final videos', 'media_type' => 'video', 'catalogue_mode' => 'managed', 'status' => 'draft', 'visibility' => 'private', 'storage_disk' => 'local', 'storage_prefix' => 'review/']);
        $asset = MediaAsset::create(['media_collection_id' => $album->id, 'media_type' => 'video', 'storage_disk' => 'local', 'storage_key' => 'review/'.$event->uuid.'/opening.mp4', 'status' => 'available', 'is_visible' => false]);
        Storage::disk('local')->put($asset->storage_key, 'test mp4 bytes');
        $batch->files()->create(['original_filename' => 'Opening.mp4', 'byte_count' => 14, 'sha256' => str_repeat('a', 64), 'storage_disk' => 'local', 'storage_key' => $asset->storage_key, 'media_asset_id' => $asset->id, 'verified_at' => now()]);
        ConcertTrackerTask::create(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'concert_edited', 'status' => 'complete']);
        $quality = app(ConcertQualityChecklist::class);
        $task = app(ConcertTracker::class)->detail($event, 'quality_check')['task'];
        $quality->save($task, $admin, $quality->keys(), $quality->fingerprint($task));

        if ($emailed) {
            $detail = app(ConcertTracker::class)->detail($event, 'approval_link_email');
            ConcertTrackerEmailDelivery::create(['scheduling_event_id' => $event->id, 'concert_tracker_task_id' => $detail['task']->id,
                'concert_tracker_email_template_id' => $detail['template']->id, 'recipient_email' => $director->email,
                'subject' => 'Ready', 'body' => 'Ready', 'status' => 'sent', 'sent_at' => now()]);
        }

        return [$admin, $director, $event->fresh(), $concert, $batch];
    }
}
