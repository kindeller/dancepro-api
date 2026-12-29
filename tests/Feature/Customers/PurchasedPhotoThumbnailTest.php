<?php

namespace Tests\Feature\Customers;

use App\Features\Customers\Services\PurchasedPhotoThumbnail;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Models\MediaCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchasedPhotoThumbnailTest extends TestCase
{
    use RefreshDatabase;

    public function test_lost_derivative_is_regenerated_from_a_remote_photo_without_changing_original(): void
    {
        Storage::fake('local');
        Storage::fake('remote-photos');
        config(['filesystems.disks.remote-photos.driver' => 's3']);
        $image = imagecreatetruecolor(800, 600);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 80, 120));
        ob_start();
        imagejpeg($image);
        $original = ob_get_clean();
        unset($image);
        Storage::disk('remote-photos')->put('original.jpg', $original);
        $collection = MediaCollection::factory()->create(['media_type' => 'photo']);
        $asset = MediaAsset::factory()->create([
            'media_collection_id' => $collection->id, 'media_type' => 'photo',
            'mime_type' => 'image/jpeg', 'storage_disk' => 'remote-photos', 'storage_key' => 'original.jpg',
            'thumbnail_storage_disk' => 'local', 'thumbnail_storage_key' => 'lost.jpg',
            'metadata' => ['sha256' => hash('sha256', $original)],
        ]);

        $response = app(PurchasedPhotoThumbnail::class)->response($asset);
        ob_start();
        $response->sendContent();
        $bytes = ob_get_clean();
        $this->assertSame([480, 360], array_slice(getimagesizefromstring($bytes), 0, 2));
        $this->assertNotSame($original, $bytes);
        $this->assertSame($original, Storage::disk('remote-photos')->get('original.jpg'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}
