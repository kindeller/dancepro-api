<?php

namespace Tests\Feature\Tracking;

use App\Features\Bookings\Models\ConcertBooking;
use App\Features\Bookings\Models\ConcertBookingItem;
use App\Features\Concerts\Actions\ResolveConcertPlaybackSource;
use App\Features\Concerts\Models\Concert;
use App\Features\Concerts\Services\ConcertStoredFiles;
use App\Features\Crew\Models\CrewProfile;
use App\Features\Customers\Models\CustomerStudio;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Services\S3MediaStorage;
use App\Features\Programmes\Models\ConcertVideoBatch;
use App\Features\Programmes\Services\ConcertVideoUploads;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Features\Studios\Models\StudioEventFile;
use App\Features\Tracking\Jobs\SendConcertTrackerEmail;
use App\Features\Tracking\Models\ConcertTrackerEmailDelivery;
use App\Features\Tracking\Models\ConcertTrackerTask;
use App\Features\Tracking\Services\ConcertQualityChecklist;
use App\Features\Tracking\Services\ConcertTracker;
use App\Features\Tracking\Services\ConcertVideoReadiness;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ConcertVideoUploadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_queue_verification_finished_signal_and_studio_inclusions_control_readiness(): void
    {
        [$admin, $event] = $this->fixture();
        $event->concertBookingItem->update(['approval_status' => 'approved']);
        $concert = $event->concertBookingItem->concert;
        $event->update(['studio_id' => $concert->studio_id]);
        $this->mock(S3MediaStorage::class, function (MockInterface $mock): void {
            $mock->shouldReceive('presignPut')->once()->andReturn(['url' => 'https://uploads.example.test/video', 'headers' => []]);
            $mock->shouldReceive('head')->twice()->andReturn(['size' => 10, 'checksum_sha256' => base64_encode(hex2bin(str_repeat('a', 64)))],
                ['size' => 20, 'checksum_sha256' => base64_encode(hex2bin(str_repeat('b', 64)))]);
        });
        $payload = ['batch_uuid' => (string) Str::uuid(), 'files' => [
            ['file_uuid' => (string) Str::uuid(), 'file_name' => 'Act 1.mp4', 'byte_count' => 10, 'sha256' => str_repeat('a', 64)],
            ['file_uuid' => (string) Str::uuid(), 'file_name' => 'Act 2.mp4', 'byte_count' => 20, 'sha256' => str_repeat('b', 64)],
        ]];
        $base = '/api/staff/events/'.$event->uuid.'/concert-videos/batches';
        $this->apiAs($admin)->postJson($base, $payload)->assertOk()->assertJsonPath('data.queued', 2)->assertJsonPath('data.verified', 0);
        $batch = ConcertVideoBatch::where('uuid', $payload['batch_uuid'])->firstOrFail();
        $path = $base.'/'.$batch->uuid;
        $this->postJson($path.'/complete', ['all_items_included' => true])->assertConflict();
        $this->postJson($path.'/files/'.$payload['files'][0]['file_uuid'].'/address')->assertOk()->assertJsonPath('data.verified', false);
        $this->postJson($path.'/files/'.$payload['files'][0]['file_uuid'].'/verify')->assertOk()->assertJsonPath('data.verified', 1);
        $this->postJson($path.'/complete', ['all_items_included' => true])->assertConflict();
        $this->postJson($path.'/files/'.$payload['files'][1]['file_uuid'].'/verify')->assertOk()->assertJsonPath('data.verified', 2);
        $this->assertFalse(app(ConcertVideoReadiness::class)->page($event)['ready']);
        $this->postJson($path.'/complete', ['all_items_included' => false])->assertUnprocessable();
        $this->postJson($path.'/complete', ['all_items_included' => true])->assertOk();
        $this->postJson($path.'/complete', ['all_items_included' => true])->assertOk();
        $this->assertSame(2, MediaAsset::count());
        $this->assertSame(0, MediaAsset::where('is_visible', true)->count());
        $this->assertSame($admin->id, $batch->fresh()->completed_by_user_id);
        ConcertTrackerTask::create(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'concert_edited', 'status' => 'complete']);
        $quality = app(ConcertQualityChecklist::class);
        $task = app(ConcertTracker::class)->detail($event, 'quality_check')['task'];
        $quality->save($task, $admin, $quality->keys(), $quality->fingerprint($task));
        $studioFile = StudioEventFile::create(['scheduling_event_id' => $event->id, 'kind' => 'studio_video', 'status' => 'approved', 'is_current' => true,
            'disk' => 'local', 'storage_key' => 'opening.mp4', 'original_name' => 'Opening slideshow.mp4', 'size_bytes' => 123,
            'mime_type' => 'video/mp4', 'uploaded_by_user_id' => $admin->id, 'uploaded_at' => now()]);
        $this->assertFalse(app(ConcertVideoReadiness::class)->page($event)['ready']);
        $inclusions = route('admin.concert-tracker.video-inclusions.update', $event);
        $this->actingAs($admin, 'web')->patch($inclusions, ['batch_uuid' => $batch->uuid, 'inclusions' => [$studioFile->uuid => $payload['files'][0]['file_uuid']]])->assertSessionHasNoErrors();
        $this->assertSame($payload['files'][0]['file_uuid'], $batch->fresh()->studio_inclusions[$studioFile->uuid]['file_uuid'] ?? null);
        $ready = app(ConcertVideoReadiness::class)->page($event);
        $this->assertTrue($ready['ready'], implode(' ', $ready['blockers']));
        $this->get(route('admin.concert-tracker.tasks.show', [$event, 'video_uploaded']))->assertOk()->assertSee('Ready to send to the studio.')->assertSee('Opening slideshow.mp4')->assertSee('2 of 2 videos verified');
        $this->get(route('admin.concerts.edit', $concert))->assertOk()
            ->assertSee('Act 1.mp4')->assertSee('Act 2.mp4')->assertSee('Ready for approval email')
            ->assertDontSee('Upload media')->assertDontSee('name="is_visible"', false);
        $studioFile->update(['status' => 'pending']);
        $this->assertFalse(app(ConcertVideoReadiness::class)->page($event)['ready']);
        $studioFile->update(['status' => 'approved', 'is_current' => false]);
        $replacement = $studioFile->replicate(['uuid']);
        $replacement->is_current = true;
        $replacement->save();
        $this->assertFalse(app(ConcertVideoReadiness::class)->page($event)['ready']);
        $new = $payload;
        $new['batch_uuid'] = (string) Str::uuid();
        foreach ($new['files'] as &$file) {
            $file['file_uuid'] = (string) Str::uuid();
        } unset($file);
        $this->apiAs($admin)->postJson($base, $new)->assertOk()->assertJsonPath('data.verified', 2);
        $this->assertFalse(app(ConcertVideoReadiness::class)->page($event)['ready']);
        $this->postJson($path.'/complete', ['all_items_included' => true])->assertConflict();
        $this->actingAs($admin, 'web')->patchJson($inclusions, ['batch_uuid' => $batch->uuid, 'inclusions' => []])->assertConflict();
    }

    public function test_only_admin_staff_or_assigned_editor_can_upload_and_bad_files_cannot_complete(): void
    {
        [$admin, $event] = $this->fixture();
        $editor = User::factory()->crew()->create();
        CrewProfile::factory()->create(['user_id' => $editor->id]);
        $base = '/api/staff/events/'.$event->uuid.'/concert-videos/batches';
        $payload = ['batch_uuid' => (string) Str::uuid(), 'files' => [
            ['file_uuid' => (string) Str::uuid(), 'file_name' => 'Concert.mp4', 'byte_count' => 10, 'sha256' => str_repeat('a', 64)],
        ]];
        $this->apiAs($editor)->postJson($base, $payload)->assertForbidden();
        ConcertTrackerTask::create(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'concert_edited', 'status' => 'in_progress', 'assignee_user_id' => $editor->id]);
        $bad = $payload;
        $bad['files'][0]['file_name'] = '../Concert.mp4';
        $this->postJson($base, $bad)->assertUnprocessable();
        $bad['files'][0]['file_name'] = 'Concert.mp4';
        $bad['files'][0]['byte_count'] = 5368709121;
        $this->postJson($base, $bad)->assertUnprocessable();
        $this->postJson($base, $payload)->assertOk();
        $path = $base.'/'.$payload['batch_uuid'];
        $this->mock(S3MediaStorage::class, fn (MockInterface $mock) => $mock->shouldReceive('head')->once()->andReturn(['size' => 10, 'checksum_sha256' => 'wrong']));
        $this->postJson($path.'/files/'.$payload['files'][0]['file_uuid'].'/verify')->assertConflict();
        $this->postJson($path.'/complete', ['all_items_included' => true])->assertConflict();
        $this->apiAs($admin)->postJson($path.'/complete', ['all_items_included' => true])->assertNotFound();
        $this->apiAs(User::factory()->customer()->create())->postJson($base, $payload)->assertForbidden();
    }

    public function test_studio_videos_are_separate_ordered_files_with_optional_professional_names(): void
    {
        [$admin, $event] = $this->fixture();
        Storage::fake('local');
        $studio = StudioEventFile::create([
            'scheduling_event_id' => $event->id, 'kind' => 'studio_video', 'status' => 'approved', 'is_current' => true,
            'disk' => 'local', 'storage_key' => 'studio/raw.mp4', 'original_name' => 'messy studio FINAL v2.mp4',
            'mime_type' => 'video/mp4', 'size_bytes' => 12, 'uploaded_by_user_id' => $admin->id, 'uploaded_at' => now(),
        ]);
        Storage::disk('local')->put($studio->storage_key, 'studio-video');
        $service = app(ConcertVideoUploads::class);
        $batch = $service->begin($event, $admin, ['batch_uuid' => (string) Str::uuid(), 'files' => [
            ['file_uuid' => (string) Str::uuid(), 'file_name' => '18. Waiting for tonight.mp4', 'byte_count' => 10, 'sha256' => str_repeat('a', 64)],
            ['file_uuid' => (string) Str::uuid(), 'file_name' => '19. Finale.mp4', 'byte_count' => 20, 'sha256' => str_repeat('b', 64)],
        ]]);
        $batch->files()->update(['verified_at' => now()]);
        $service->complete($event, $batch, $admin);
        $batch->refresh();
        $this->assertTrue($batch->studio_delivery['keep_original_names']);
        $data = app(ConcertVideoReadiness::class)->page($event);
        $this->assertSame(2, $data['queued']);
        $this->assertSame(['18. Waiting for tonight.mp4', '19. Finale.mp4', 'messy studio FINAL v2.mp4'], $data['deliveryFiles']->pluck('original_filename')->all());
        $this->assertSame(3, MediaAsset::count());
        $url = route('admin.concert-tracker.video-inclusions.update', $event);
        $payload = ['batch_uuid' => $batch->uuid, 'keep_original_names' => false,
            'studio_files' => [$studio->uuid => ['name' => 'Senior Highlights', 'prefix' => '18a.']]];
        $this->actingAs($admin)->patch($url, $payload)->assertSessionHasNoErrors();
        $this->patch($url, $payload)->assertSessionHasNoErrors();
        $data = app(ConcertVideoReadiness::class)->page($event);
        $this->assertSame(['18. Waiting for tonight.mp4', '18a. Senior Highlights.mp4', '19. Finale.mp4'], $data['deliveryFiles']->pluck('original_filename')->all());
        $asset = $data['deliveryFiles'][1]->asset;
        $this->assertSame(1, $asset->sort_order);
        $this->assertFalse($asset->is_visible);
        $this->assertSame($studio->storage_key, $asset->storage_key);
        $this->assertSame('messy studio FINAL v2.mp4', $studio->fresh()->original_name);
        $this->assertSame(3, MediaAsset::count());
        $this->get(route('admin.concert-tracker.tasks.show', [$event, 'video_uploaded']))->assertOk()
            ->assertSee('Position prefix')->assertSee('18a. Senior Highlights.mp4')->assertDontSee('Confirm which final export');
        $bad = $payload;
        $bad['studio_files'][$studio->uuid]['name'] = '../unsafe';
        $this->patchJson($url, $bad)->assertUnprocessable();
        $bad['studio_files'][$studio->uuid] = ['name' => '19. Finale', 'prefix' => ''];
        $this->patchJson($url, $bad)->assertUnprocessable();
        $bad = $payload;
        $bad['studio_files'][(string) Str::uuid()] = ['name' => 'Other event', 'prefix' => '2a'];
        $this->patchJson($url, $bad)->assertUnprocessable();
        $this->actingAs(User::factory()->customer()->create())->patchJson($url, $payload)->assertForbidden();
        $this->actingAs($admin);
        $payload['keep_original_names'] = true;
        $this->patch($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame('Senior Highlights.mp4', $asset->fresh()->original_filename);
        $studio->update(['scan_status' => 'pending']);
        $this->assertCount(2, app(ConcertVideoReadiness::class)->page($event)['deliveryFiles']);
        $studio->update(['scan_status' => 'clean', 'is_current' => false]);
        $replacement = $studio->replicate(['uuid']);
        $replacement->is_current = true;
        $replacement->save();
        $this->assertCount(2, app(ConcertVideoReadiness::class)->page($event)['deliveryFiles']);
        $this->patchJson($url, $payload)->assertUnprocessable();
    }

    public function test_private_studio_originals_use_signed_storage_delivery_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        config(['operations.filesystem_disk' => 's3', 'filesystems.disks.s3.driver' => 's3', 'filesystems.disks.s3.visibility' => 'private']);
        $asset = new MediaAsset(['storage_disk' => 's3', 'storage_key' => 'studio/approved.mp4',
            'metadata' => ['studio_event_file_uuid' => (string) Str::uuid()]]);
        $disk = \Mockery::mock(FilesystemAdapter::class);
        Storage::shouldReceive('disk')->with('s3')->andReturn($disk);
        $disk->shouldReceive('exists')->with('studio/approved.mp4')->times(3)->andReturnTrue();
        $disk->shouldReceive('temporaryUrl')->with('studio/approved.mp4', \Mockery::type(\DateTimeInterface::class), ['ResponseContentType' => 'video/mp4'])
            ->once()->andReturn('https://private.example.test/signed-stream');
        $disk->shouldReceive('temporaryUrl')->with('studio/approved.mp4', \Mockery::type(\DateTimeInterface::class), \Mockery::on(fn ($options) => str_contains(rawurldecode($options['ResponseContentDisposition'] ?? ''), '18a. Highlights.mp4')))
            ->once()->andReturn('https://private.example.test/signed-download');
        $stored = app(ConcertStoredFiles::class);
        $this->assertTrue($stored->usesStoredOriginal($asset));
        $asset->uuid = (string) Str::uuid();
        $asset->setRelation('collection', new MediaCollection(['uuid' => (string) Str::uuid()]));
        $this->assertSame('studio/approved.mp4', app(ResolveConcertPlaybackSource::class)->execute($asset, true)->key);
        $this->assertSame('https://private.example.test/signed-stream', $stored->playback($asset, 'unused-local-url')['url']);
        $this->assertSame('https://private.example.test/signed-download', $stored->response($asset, '18a. Highlights.mp4')->getTargetUrl());
        config(['filesystems.disks.s3.visibility' => 'public']);
        $this->expectException(HttpException::class);
        $stored->ensureAllowed('s3');
    }

    private function apiAs(User $user): static
    {
        $user->withAccessToken($user->createToken('Upload test', ['concert-media:upload'])->accessToken);

        return $this->actingAs($user, 'sanctum');
    }

    public function test_signed_local_concert_upload_transfers_verifies_and_prevents_overwriting_verified_files(): void
    {
        [$admin, $event] = $this->fixture();
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->withoutMiddleware(PreventRequestForgery::class);
        config()->set('filesystems.disks.s3_concerts.driver', 'local');
        $bytes = 'local concert mp4';
        $base = '/api/staff/events/'.$event->uuid.'/concert-videos/batches';
        $payload = ['batch_uuid' => (string) Str::uuid(), 'files' => [
            ['file_uuid' => (string) Str::uuid(), 'file_name' => 'Concert.mp4', 'byte_count' => strlen($bytes), 'sha256' => hash('sha256', $bytes)],
        ]];
        $this->apiAs($admin)->postJson($base, $payload)->assertOk();
        $path = $base.'/'.$payload['batch_uuid'].'/files/'.$payload['files'][0]['file_uuid'];
        $url = $this->postJson($path.'/address')->assertOk()->json('data.upload.url');
        $this->call('PUT', $url.'&key=tampered', [], [], [], [], $bytes)->assertForbidden();
        $this->call('PUT', $url, [], [], [], [], $bytes)->assertOk();
        $this->postJson($path.'/verify')->assertOk()->assertJsonPath('data.verified', 1);
        $this->call('PUT', $url, [], [], [], [], $bytes)->assertNotFound();
        $batch = ConcertVideoBatch::where('uuid', $payload['batch_uuid'])->firstOrFail();
        Storage::disk('s3_concerts')->assertExists($batch->files()->first()->storage_key);
        Mail::fake();
        Queue::fake();
        Storage::fake('local');
        $studioFile = StudioEventFile::create(['scheduling_event_id' => $event->id, 'kind' => 'studio_video',
            'status' => 'approved', 'is_current' => true, 'disk' => 'local', 'storage_key' => 'studio/slideshow.mp4',
            'original_name' => 'slideshow FINAL draft.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 12,
            'uploaded_by_user_id' => $admin->id, 'uploaded_at' => now()]);
        Storage::disk('local')->put($studioFile->storage_key, 'studio-video');
        $this->postJson($base.'/'.$batch->uuid.'/complete', ['all_items_included' => true])->assertOk();
        $studioNames = ['batch_uuid' => $batch->uuid, 'keep_original_names' => false,
            'studio_files' => [$studioFile->uuid => ['name' => 'Senior Highlights', 'prefix' => '18a']]];
        $this->actingAs($admin, 'web')->patch(route('admin.concert-tracker.video-inclusions.update', $event), $studioNames)->assertSessionHasNoErrors();
        $studioAsset = MediaAsset::where('metadata->studio_event_file_uuid', $studioFile->uuid)->firstOrFail();
        $concert = $event->concertBookingItem->concert;
        $concert->update(['event_date' => $event->event_date]);
        $event->update(['studio_id' => $concert->studio_id]);
        $director = User::factory()->customer()->create();
        StudioAccountAccess::create(['studio_id' => $concert->studio_id, 'user_id' => $director->id,
            'email' => $director->email, 'role' => 'owner', 'status' => 'active']);
        ConcertTrackerTask::create(['scope_type' => 'event', 'scope_id' => $event->id, 'task_key' => 'concert_edited', 'status' => 'complete']);
        $quality = app(ConcertQualityChecklist::class);
        $task = app(ConcertTracker::class)->detail($event, 'quality_check')['task'];
        $quality->save($task, $admin, $quality->keys(), $quality->fingerprint($task));
        $event = $event->fresh();
        $this->assertTrue(app(ConcertVideoReadiness::class)->page($event)['ready']);
        $this->actingAs($admin, 'web')->post(route('admin.concert-tracker.tasks.email.send', [$event, 'approval_link_email']),
            ['recipient_email' => $director->email])->assertRedirect()->assertSessionHasNoErrors();
        $delivery = ConcertTrackerEmailDelivery::latest('id')->firstOrFail();
        (new SendConcertTrackerEmail($delivery->id))->handle();
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->actingAs($director, 'web')->get(route('customer.concert-review.show', $event))->assertOk()->assertSee('18a. Senior Highlights.mp4');
        $this->get(route('customer.concert-review.video', [$event, $studioFile->uuid]))->assertOk();
        $this->get(route('customer.concert-review.download', [$event, $studioFile->uuid]))->assertForbidden();
        $this->get(route('concerts.show', $concert))->assertNotFound();
        $file = $batch->files()->first();
        $this->get(route('customer.concert-review.video', [$event, $file->uuid]))->assertOk();
        $this->post(route('customer.concert-review.release', $event), ['revision' => 0, 'batch_uuid' => $batch->uuid, 'confirm_release' => true])
            ->assertSessionHasNoErrors();
        $concert->refresh();
        $this->get(route('customer.concert-review.download', [$event, $studioFile->uuid]))->assertDownload('18a. Senior Highlights.mp4');
        $this->assertTrue($concert->isPubliclyAvailable());
        $this->actingAs($admin, 'web')->patchJson(route('admin.concert-tracker.video-inclusions.update', $event), $studioNames)->assertUnprocessable();
        $customer = User::factory()->customer()->create();
        CustomerStudio::create(['user_id' => $customer->id, 'studio_id' => $concert->studio_id, 'access_verified_at' => now()]);
        $this->actingAs($customer, 'web')->get(route('concerts.media.stream', [$concert, $file->asset]))->assertForbidden();
        $this->post(route('customer.media.concerts.store'), ['year' => $concert->event_date->year, 'concert_code' => $concert->codeGroup->code_encrypted])->assertSessionHasNoErrors();
        $this->getJson(route('concerts.media.playback', [$concert, $file->asset]))->assertOk()->assertJsonPath('data.format', 'progressive');
        $this->get(route('concerts.media.download', [$concert, $file->asset]))->assertDownload('Concert.mp4');
        $this->getJson(route('concerts.media.playback', [$concert, $studioAsset]))->assertOk()->assertJsonPath('data.format', 'progressive');
        $this->get(route('concerts.media.download', [$concert, $studioAsset]))->assertDownload('18a. Senior Highlights.mp4');
        $studioFile->update(['scan_status' => 'blocked']);
        $this->getJson(route('concerts.media.playback', [$concert, $studioAsset]))->assertNotFound();
        $this->get(route('concerts.media.download', [$concert, $studioAsset]))->assertNotFound();
        $this->assertSame('studio-video', Storage::disk('local')->get($studioFile->storage_key));
        $this->assertSame($bytes, Storage::disk('s3_concerts')->get($file->storage_key));

    }

    private function fixture(): array
    {
        Storage::fake('s3_concerts');
        $admin = User::factory()->admin()->create();
        $event = SchedulingEvent::create(['name' => 'Upload concert', 'event_type' => 'concert', 'event_date' => today()->addDays(10)]);
        $booking = ConcertBooking::create(['status' => 'approved', 'studio_name' => 'Upload studio', 'contact_name' => 'Director',
            'contact_email' => 'upload@example.test', 'contact_phone' => '0400000000', 'wants_concert_videography' => true]);
        $item = ConcertBookingItem::create(['concert_booking_id' => $booking->id, 'scheduling_event_id' => $event->id,
            'item_type' => 'concert', 'title' => $event->name, 'event_date' => $event->event_date, 'starts_at' => '18:00', 'finishes_at' => '20:00', 'venue_name' => 'Theatre', 'venue_address' => 'Street']);
        Concert::factory()->create(['concert_booking_item_id' => $item->id]);

        return [$admin, $event];
    }
}
