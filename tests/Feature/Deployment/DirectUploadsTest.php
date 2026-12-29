<?php

namespace Tests\Feature\Deployment;

use App\Features\Operations\Services\GuardDuty\GuardDutyScanner;
use App\Features\Operations\Services\MalwareDetected;
use App\Features\Operations\Services\ScanLimitExceeded;
use App\Features\Scheduling\Models\SchedulingEvent;
use App\Features\Studios\Jobs\ScanStudioEventFile;
use App\Features\Studios\Models\Studio;
use App\Features\Studios\Models\StudioAccountAccess;
use App\Features\Studios\Models\StudioEventFile;
use App\Models\User;
use App\Shared\Uploads\Models\DirectUpload;
use App\Shared\Uploads\Services\S3UploadedFile;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DirectUploadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(PreventRequestForgery::class);
        config(['uploads.direct_enabled' => true, 'operations.filesystem_disk' => 's3', 'filesystems.disks.s3.driver' => 'local', 'operations.malware_scan.enabled' => false]);
        Storage::fake('s3');
        Storage::fake('local');
        Queue::fake();
    }

    public function test_studio_multipart_upload_is_tracked_and_blocked_until_scanning_finishes(): void
    {
        [$customer, $event] = $this->studio();
        $upload = $this->start($customer, $event);
        $file = $upload->studioFile;
        $this->assertFalse($file->is_current);
        $this->assertNull($file->uploaded_at);
        $this->actingAs($customer)->get(route('studio-event-files.download', $file))->assertStatus(409);
        $this->finish($upload);
        Queue::assertPushed(ScanStudioEventFile::class);
        $this->assertSame('pending', $file->fresh()->scan_status);
        $this->assertFalse($file->fresh()->is_current);
        app()->call([new ScanStudioEventFile($upload->id), 'handle']);
        $this->assertSame('skipped', $file->fresh()->scan_status);
        $this->assertTrue($file->fresh()->is_current);
        $this->assertSame('received', $file->fresh()->status);
        $this->get(route('studio-event-files.download', $file))->assertOk();
        Storage::disk('local')->assertDirectoryEmpty('/');
        // Completion can be retried without another object upload or scan job.
        $this->postJson(route('direct-uploads.complete', $upload), ['parts' => $this->parts()])->assertOk();
        Queue::assertPushed(ScanStudioEventFile::class, 1);
    }

    public function test_upload_permissions_are_bound_to_the_studio_and_owner(): void
    {
        [$customer, $event] = $this->studio();
        $upload = $this->start($customer, $event);
        $stranger = User::factory()->customer()->create();
        $this->actingAs($stranger)->postJson(route('direct-uploads.store'), $this->input($event))->assertForbidden();
        $this->getJson(route('direct-uploads.show', $upload))->assertForbidden();
        $this->postJson(route('direct-uploads.parts', $upload), ['parts' => $this->parts()])->assertForbidden();
        $this->postJson(route('direct-uploads.complete', $upload), ['parts' => $this->parts()])->assertForbidden();
        $this->actingAs($customer)->postJson(route('direct-uploads.store'), $this->input($event) + ['replace_uuid' => $upload->studioFile->uuid])->assertForbidden();
        $this->postJson(route('direct-uploads.store'), $this->input($event, ['purpose' => 'internal', 'target_path' => '/admin/studios', 'target_method' => 'POST', 'field' => 'logo']))->assertForbidden();
    }

    public function test_infected_and_limit_blocked_files_never_become_current_or_replace_good_files(): void
    {
        [$customer, $event] = $this->studio();
        $previous = StudioEventFile::create(['scheduling_event_id' => $event->id, 'kind' => 'programme', 'status' => 'approved', 'disk' => 's3', 'storage_key' => 'previous', 'original_name' => 'previous.pdf', 'size_bytes' => 10, 'uploaded_at' => now()]);
        foreach ([new MalwareDetected('Infected'), new ScanLimitExceeded('Too large')] as $exception) {
            $upload = $this->start($customer, $event, ['kind' => 'programme']);
            $this->finish($upload);
            $this->stageForGuardDuty($upload);
            $this->mock(GuardDutyScanner::class)->shouldReceive('release')->once()->andThrow($exception);
            app()->call([new ScanStudioEventFile($upload->id), 'handle']);
            $this->assertFalse($upload->studioFile->fresh()->isAvailable());
            $this->assertFalse($upload->studioFile->fresh()->is_current);
            $this->assertTrue($previous->fresh()->is_current);
            $this->get(route('studio-event-files.download', $upload->studioFile))->assertStatus(409);
        }
        $admin = User::factory()->admin()->create();
        $review = route('admin.concert-tracker.studio-event-files.review', $upload->studioFile);
        $this->actingAs($admin)->patch($review, ['status' => 'approved'])->assertStatus(409);
        $this->patch($review, ['status' => 'withdrawn'])->assertSessionHasErrors('review_note');
        $this->patch($review, ['status' => 'withdrawn', 'review_note' => 'Studio will supply a safe smaller file.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $upload->studioFile->fresh()->status);
        $this->assertSame('cancelled', $upload->fresh()->status);
        Storage::disk('s3')->assertExists($upload->storage_key);
        $this->assertTrue($previous->fresh()->is_current);
        (new ScanStudioEventFile($upload->id))->failed(new RuntimeException('Old duplicate failure'));
        $this->assertSame('withdrawn', $upload->studioFile->fresh()->status);
    }

    public function test_internal_reference_uses_existing_form_validation_and_cannot_be_used_by_another_user_or_form(): void
    {
        $admin = User::factory()->admin()->create();
        [, $event] = $this->studio();
        $upload = $this->start($admin, $event, ['purpose' => 'internal', 'target_path' => '/admin/studios', 'target_method' => 'POST', 'field' => 'logo']);
        $this->finish($upload);
        $reference = ['_direct_uploads' => json_encode(['logo' => $upload->uuid])];
        // Text bytes cannot pass image validation merely by claiming an image MIME type.
        $this->post('/admin/studios', $reference + ['name' => 'Direct studio'])->assertSessionHasErrors('logo');
        $this->actingAs(User::factory()->admin()->create())->post('/admin/studios', $reference + ['name' => 'Other'])->assertNotFound();
        $this->actingAs($admin)->post('/admin/venues', $reference)->assertForbidden();
        $remote = new S3UploadedFile($upload->fresh());
        $this->assertSame('text/plain', $remote->getMimeType());
        $path = $remote->store('internal-documents', 's3');
        $this->assertSame('123456789', Storage::disk('s3')->get($path));
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_checksum_mismatch_and_invalid_parts_cannot_complete_an_upload(): void
    {
        [$customer, $event] = $this->studio();
        $upload = $this->start($customer, $event);
        $this->postJson(route('direct-uploads.parts', $upload), ['parts' => [['part_number' => 2, 'checksum_crc64nvme' => 'rosUhgp5mIg=']]])->assertUnprocessable();
        $this->postJson(route('direct-uploads.complete', $upload), ['parts' => []])->assertUnprocessable();
        Storage::disk('s3')->put($upload->storage_key, 'different');
        $this->postJson(route('direct-uploads.complete', $upload), ['parts' => $this->parts()])->assertUnprocessable();
        $this->assertSame('uploading', $upload->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_customer_message_references_remain_bound_to_message_routes(): void
    {
        [$customer, $event] = $this->studio();
        $upload = $this->start($customer, $event, ['purpose' => 'customer', 'target_path' => '/my/messages', 'target_method' => 'POST', 'field' => 'attachment']);
        $this->finish($upload);
        $this->assertSame('complete', $upload->fresh()->status);
        $this->post('/my/messages', ['_direct_uploads' => json_encode(['attachment' => $upload->uuid])])->assertSessionHasErrors();
        $this->postJson(route('direct-uploads.store'), $this->input($event, ['purpose' => 'customer', 'target_path' => '/admin/studios', 'target_method' => 'POST', 'field' => 'attachment']))->assertUnprocessable();
        $this->postJson(route('direct-uploads.store'), $this->input($event, ['purpose' => 'customer', 'target_path' => '/my/messages', 'target_method' => 'POST', 'field' => 'attachment', 'size_bytes' => 20 * 1024 * 1024]))->assertUnprocessable();
    }

    public function test_references_are_visible_to_plain_requests_as_well_as_form_requests(): void
    {
        Route::middleware('web')->post('/admin/upload-reference-test', fn (Request $request) => response()->json([
            'name' => $request->file('attachment')?->getClientOriginalName(), 'size' => $request->file('attachment')?->getSize(),
        ]))->name('admin.upload-reference-test');
        [$customer, $event] = $this->studio();
        $upload = $this->start(User::factory()->admin()->create(), $event, ['purpose' => 'internal', 'target_path' => '/admin/upload-reference-test', 'target_method' => 'POST', 'field' => 'attachment']);
        $this->finish($upload);
        $this->postJson('/admin/upload-reference-test', ['_direct_uploads' => json_encode(['attachment' => $upload->uuid])])->assertOk()->assertJsonPath('name', 'opening.txt')->assertJsonPath('size', 9);
    }

    public function test_scanner_failure_remains_blocked_and_can_be_retried(): void
    {
        [$customer, $event] = $this->studio();
        $upload = $this->start($customer, $event);
        $this->finish($upload);
        $this->stageForGuardDuty($upload);
        $this->mock(GuardDutyScanner::class)->shouldReceive('release')->once()->andThrow(new RuntimeException('Private queue address'));
        try {
            app()->call([new ScanStudioEventFile($upload->id), 'handle']);
            $this->fail('Expected a failed scan.');
        } catch (RuntimeException) {
            $this->assertSame('error', $upload->studioFile->fresh()->scan_status);
            $this->assertStringNotContainsString('Private queue', $upload->studioFile->fresh()->scan_error);
            $this->assertFalse($upload->studioFile->fresh()->isAvailable());
        }
        $this->mock(GuardDutyScanner::class)->shouldReceive('release')->once()->andReturnUsing(function (DirectUpload $file) {
            $destination = substr($file->storage_key, strlen('incoming/'));
            Storage::disk('s3')->copy($file->storage_key, $destination);
            $file->update(['storage_key' => $destination]);
        });
        app()->call([new ScanStudioEventFile($upload->id), 'handle']);
        $this->assertTrue($upload->studioFile->fresh()->isAvailable());
    }

    public function test_unversioned_studio_upload_cannot_be_marked_clean_when_scanning_is_required(): void
    {
        [$customer, $event] = $this->studio();
        $upload = $this->start($customer, $event);
        $this->finish($upload);
        config(['operations.malware_scan.enabled' => true]);

        $this->assertThrows(fn () => app()->call([new ScanStudioEventFile($upload->id), 'handle']), RuntimeException::class);
        $this->assertFalse($upload->studioFile->fresh()->isAvailable());
    }

    private function stageForGuardDuty(DirectUpload $upload): void
    {
        // The local transport has no S3 versions. Simulate a completed intake before the worker runs.
        Storage::disk('s3')->move($upload->storage_key, 'incoming/'.$upload->storage_key);
        $upload->refresh()->update(['storage_key' => 'incoming/'.$upload->storage_key, 'guardduty_version' => 'test-version']);
    }

    private function studio(): array
    {
        $studio = Studio::create(['name' => 'Studio']);
        $customer = User::factory()->customer()->create();
        StudioAccountAccess::create(['studio_id' => $studio->id, 'user_id' => $customer->id, 'email' => $customer->email, 'role' => 'director', 'status' => 'active', 'activated_at' => now()]);
        $event = SchedulingEvent::create(['name' => 'Concert', 'event_type' => 'concert', 'event_date' => now()->addMonth(), 'studio_id' => $studio->id]);

        return [$customer, $event];
    }

    private function input(SchedulingEvent $event, array $overrides = []): array
    {
        return array_replace(['purpose' => 'studio', 'event_uuid' => $event->uuid, 'kind' => 'studio_video', 'original_name' => 'opening.txt', 'content_type' => 'image/png', 'size_bytes' => 9, 'checksum' => 'rosUhgp5mIg='], $overrides);
    }

    private function start(User $user, SchedulingEvent $event, array $overrides = []): DirectUpload
    {
        $uuid = $this->actingAs($user)->postJson(route('direct-uploads.store'), $this->input($event, $overrides))->assertCreated()->json('data.uuid');

        return DirectUpload::where('uuid', $uuid)->firstOrFail();
    }

    private function parts(): array
    {
        return [['part_number' => 1, 'checksum_crc64nvme' => 'rosUhgp5mIg=', 'etag' => '"'.md5('123456789').'"']];
    }

    private function finish(DirectUpload $upload): void
    {
        $signed = $this->postJson(route('direct-uploads.parts', $upload), ['parts' => $this->parts()])->assertOk()->json('data.parts.0.url');
        $this->call('PUT', $signed, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], '123456789')->assertOk();
        $this->postJson(route('direct-uploads.complete', $upload), ['parts' => $this->parts()])->assertOk();
    }
}
