<?php

namespace Tests\Feature\Deployment;

use App\Features\Customers\Jobs\BuildCustomerMediaArchive;
use App\Features\Customers\Models\CustomerMediaArchive;
use App\Features\Customers\Models\CustomerSupportRequest;
use App\Features\Customers\Services\CustomerConversations;
use App\Features\Customers\Services\CustomerMediaArchives;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Services\MediaWatermarks;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Services\ProgrammePhotoPreview;
use App\Features\Publicity\Models\PublicitySlide;
use App\Features\Publicity\Services\SlideshowManagement;
use App\Features\Publicity\Services\SlideshowPlaylist;
use App\Models\User;
use App\Shared\Storage\TemporaryWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class DurableStorageTest extends TestCase
{
    use RefreshDatabase;

    private string $scratch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scratch = storage_path('framework/testing/durable-'.Str::uuid());
        config(['durable-storage.temporary_directory' => $this->scratch]);
        foreach (array_keys(config('durable-storage.disks')) as $responsibility) {
            config(['durable-storage.disks.'.$responsibility => 's3']);
        }
        Storage::fake('s3');
        Storage::fake('local');
        // Enforce the object-storage contract even though the test adapter is local:
        // processing must never use the disk's path or create remote directories.
        $adapter = Mockery::mock(Storage::disk('s3'))->makePartial();
        $adapter->shouldNotReceive('path');
        $adapter->shouldNotReceive('makeDirectory');
        Storage::set('s3', $adapter);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->scratch);
        parent::tearDown();
    }

    public function test_remote_photo_and_watermark_produce_a_private_derivative_and_clean_workspace(): void
    {
        $actor = User::factory()->admin()->create();
        $watermark = app(MediaWatermarks::class)->create($actor, [
            'is_default' => true, 'gallery_type' => 'competition', 'mode' => 'image', 'name' => 'Remote watermark',
        ], UploadedFile::fake()->image('mark.png', 20, 20));
        $this->assertSame('s3', $watermark->storage_disk);
        $upload = UploadedFile::fake()->image('original.jpg', 240, 160);
        $bytes = file_get_contents($upload->getRealPath());
        Storage::disk('s3')->put('photos/original.jpg', $bytes);
        $file = new ProgrammePhotoFile(['uuid' => Str::uuid(), 'storage_disk' => 's3', 'storage_key' => 'photos/original.jpg', 'sha256' => hash('sha256', $bytes)]);
        $key = app(ProgrammePhotoPreview::class)->key($file, 'thumbnail');
        $this->assertSame([240, 160], array_slice(getimagesizefromstring(Storage::disk('s3')->get($key)), 0, 2));
        $this->assertSame($bytes, Storage::disk('s3')->get($file->storage_key));
        $this->assertSame([], File::directories($this->scratch));
        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->assertStringNotContainsString('storage/', $key);
    }

    public function test_processing_failure_cleans_local_files_and_does_not_publish_original(): void
    {
        Storage::disk('s3')->put('bad.jpg', 'broken');
        $file = new ProgrammePhotoFile(['uuid' => Str::uuid(), 'storage_disk' => 's3', 'storage_key' => 'bad.jpg', 'sha256' => hash('sha256', 'broken')]);
        try {
            app(ProgrammePhotoPreview::class)->key($file, 'preview');
            $this->fail('Invalid JPEG must fail closed.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
        $this->assertSame([], File::directories($this->scratch));
        $this->assertSame(['bad.jpg'], Storage::disk('s3')->allFiles());
    }

    public function test_failed_remote_upload_still_cleans_workspace(): void
    {
        Storage::disk('s3')->shouldReceive('put')->with('result', Mockery::type('resource'))->once()->andReturn(false);
        try {
            app(TemporaryWorkspace::class)->run(function ($directory, TemporaryWorkspace $workspace): void {
                File::put($directory.'/result', 'processed');
                $workspace->upload($directory.'/result', 's3', 'result');
            });
            $this->fail('Upload failure must propagate.');
        } catch (RuntimeException) {
            $this->assertSame([], File::directories($this->scratch));
        }
    }

    public function test_large_archive_queues_once_and_persists_remote_zip_with_exact_entries(): void
    {
        Queue::fake();
        $user = User::factory()->customer()->create();
        $assets = collect(['one', 'two'])->map(function ($name) {
            Storage::disk('s3')->put('originals/'.$name, $name);

            return MediaAsset::factory()->create(['storage_disk' => 's3', 'storage_key' => 'originals/'.$name,
                'original_filename' => 'same.jpg', 'size_bytes' => 3]);
        });
        config(['durable-storage.archive_queue_threshold_bytes' => 1]);
        $service = app(CustomerMediaArchives::class);
        $event = (string) Str::uuid();
        $this->assertNull($service->request($user, 'competition', $event, 'Photos', $assets));
        $this->assertNull($service->request($user, 'competition', $event, 'Photos', $assets));
        Queue::assertPushed(BuildCustomerMediaArchive::class, 1);
        $job = Queue::pushed(BuildCustomerMediaArchive::class)->first();
        $assets[0]->update(['storage_key' => 'later-unrequested-file']);
        $job->handle($service);
        $archive = CustomerMediaArchive::sole();
        $this->assertSame('s3', $archive->storage_disk);
        app(TemporaryWorkspace::class)->run(function ($directory, TemporaryWorkspace $workspace) use ($archive): void {
            $workspace->download('s3', $archive->storage_key, $directory.'/result.zip');
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($directory.'/result.zip'));
            $this->assertSame('one', $zip->getFromName('same.jpg'));
            $this->assertSame('two', $zip->getFromName('same-2.jpg'));
            $zip->close();
        });
        $this->assertSame([], File::directories($this->scratch));
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_remote_conversation_attachment_remains_owner_only(): void
    {
        $owner = User::factory()->customer()->create();
        $other = User::factory()->customer()->create();
        $conversation = CustomerSupportRequest::create(['user_id' => $owner->id, 'type' => 'general', 'subject' => 'Private', 'message' => 'Hello', 'requested_at' => now(), 'status' => 'pending']);
        $message = $conversation->messages()->create(['author_user_id' => $owner->id, 'direction' => 'to_dancepro', 'body' => 'Hello', 'sent_at' => now()]);
        $service = app(CustomerConversations::class);
        $service->attach($message, UploadedFile::fake()->createWithContent('private.txt', 'private content'));
        $this->assertSame('s3', $message->attachment['disk']);
        $this->assertInstanceOf(StreamedResponse::class, $service->attachment($message, $owner));
        try {
            $service->attachment($message, $other);
            $this->fail('Another customer must not read private attachments.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_slide_records_remote_disk_and_keeps_existing_local_records_readable(): void
    {
        $actor = User::factory()->admin()->create();
        app(SlideshowManagement::class)->saveSlide(null, ['title' => 'Advert', 'image' => UploadedFile::fake()->image('advert.jpg')], $actor);
        $slide = PublicitySlide::sole();
        $this->assertSame('s3', $slide->storage_disk);
        $this->assertTrue(Storage::disk('s3')->exists($slide->image_key));
        $this->assertSame('s3', app(SlideshowPlaylist::class)->imageDisk('slide-'.$slide->uuid));
        $slide->update(['storage_disk' => null]);
        $this->assertSame('local', app(SlideshowPlaylist::class)->imageDisk('slide-'.$slide->uuid));
    }
}
