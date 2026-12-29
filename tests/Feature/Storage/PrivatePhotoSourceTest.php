<?php

namespace Tests\Feature\Storage;

use App\Features\Media\Services\PrivatePhotoSource;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PrivatePhotoSourceTest extends TestCase
{
    public function test_remote_staging_is_removed_when_processing_fails(): void
    {
        Storage::fake('remote-photos');
        config(['filesystems.disks.remote-photos.driver' => 's3']);
        Storage::disk('remote-photos')->put('photo.jpg', 'test bytes');
        $path = null;
        try {
            app(PrivatePhotoSource::class)->withPath('remote-photos', 'photo.jpg', function (string $source) use (&$path): void {
                $path = $source;
                $this->assertSame(0600, fileperms($source) & 0777);
                throw new RuntimeException('Processing failed');
            });
            $this->fail('The processing error must be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Processing failed', $exception->getMessage());
        }
        $this->assertNotNull($path);
        $this->assertFileDoesNotExist($path);
        Storage::disk('remote-photos')->assertExists('photo.jpg');
    }

    public function test_oversized_remote_originals_are_rejected_before_processing(): void
    {
        Storage::fake('remote-photos');
        config(['filesystems.disks.remote-photos.driver' => 's3', 'media.max_single_upload_bytes' => 4]);
        Storage::disk('remote-photos')->put('photo.jpg', 'too large');
        $before = glob(config('durable-storage.temporary_directory').'/*');
        try {
            app(PrivatePhotoSource::class)->withPath('remote-photos', 'photo.jpg', fn () => $this->fail('Must not process oversized sources'));
            $this->fail('Oversized source must fail.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        }
        $this->assertSame($before, glob(config('durable-storage.temporary_directory').'/*'));
    }
}
