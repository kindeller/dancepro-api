<?php

namespace App\Features\Customers\Services;

use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Services\MediaWatermarkRenderer;
use App\Features\Media\Services\MediaWatermarks;
use App\Features\Media\Services\PhotoOrientation;
use App\Features\Media\Services\PrivatePhotoSource;
use App\Features\Programmes\Services\PreparedPhotoVariants;
use App\Shared\Storage\TemporaryWorkspace;
use GdImage;
use Illuminate\Support\Facades\Storage;

class ConcertPhotoPreview
{
    public function __construct(private readonly MediaWatermarks $watermarks, private readonly MediaWatermarkRenderer $renderer) {}

    public function key(MediaAsset $asset, string $size): string
    {
        abort_unless($asset->storage_disk && $asset->mime_type === 'image/jpeg', 404);
        abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);

        $diskName = config('durable-storage.disks.derivatives');
        $edge = $size === 'cover' ? 600 : ($size === 'thumbnail' ? 480 : 1600);
        $watermark = $size === 'cover' ? $this->watermarks->galleryCover() : $this->watermarks->concert($asset->collection);
        $digest = $asset->metadata['sha256'] ?? null;
        if ($digest) {
            $prepared = app(PreparedPhotoVariants::class)->key($digest, $watermark, $size);
            if ($prepared !== null) {
                return $prepared;
            }
            $key = $this->cacheKey($asset, $edge, $watermark, $digest);
            if (Storage::disk($diskName)->exists($key)) {
                return $key;
            }
        }

        return app(PrivatePhotoSource::class)->withPath($asset->storage_disk, $asset->storage_key,
            function (string $source) use ($asset, $digest, $edge, $watermark, $size, $diskName): string {
                $actual = hash_file('sha256', $source);
                abort_unless($actual !== false && ($digest === null || hash_equals($digest, $actual)), 503, 'Stored photo verification failed.');
                if ($asset->exists && $digest === null) {
                    $asset->update(['metadata' => array_merge($asset->metadata ?? [], ['sha256' => $actual])]);
                }
                $key = $this->cacheKey($asset, $edge, $watermark, $actual);
                if (! Storage::disk($diskName)->exists($key)) {
                    app(TemporaryWorkspace::class)->run(function (string $directory, TemporaryWorkspace $workspace) use ($source, $edge, $watermark, $size, $diskName, $key): void {
                        $destination = $directory.'/preview.jpg';
                        $this->render($source, $destination, $edge, $watermark, $size === 'cover');
                        $workspace->upload($destination, $diskName, $key);
                    });
                }

                return $key;
            });
    }

    private function cacheKey(MediaAsset $asset, int $edge, array $watermark, string $digest): string
    {
        return 'concert-previews/'.$asset->uuid.'/'.hash('sha256', 'v3:'.$digest.':'.$edge.':'.$watermark['fingerprint']).'.jpg';
    }

    private function render(string $source, string $destination, int $edge, array $watermark, bool $cover): void
    {
        $info = @getimagesize($source);
        abort_unless($info && $info[2] === IMAGETYPE_JPEG && $info[0] > 0 && $info[1] > 0
            && config('programme-media.max_image_pixels') >= $info[0] * $info[1], 503);
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $needed = ($info[0] * $info[1] + $edge * $edge * 3) * 8 + 16777216;
        abort_if($limit > 0 && memory_get_usage(true) + $needed > $limit, 503, 'Photo preview exceeds the processing memory limit.');
        $original = @imagecreatefromjpeg($source);
        abort_unless($original instanceof GdImage, 503);
        $scale = min(1, $edge / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $preview = imagecreatetruecolor($width, $height);
        imagecopyresampled($preview, $original, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
        unset($original);
        $exif = function_exists('exif_read_data') ? @exif_read_data($source, 'IFD0') : false;
        $preview = app(PhotoOrientation::class)->apply($preview, (int) ($exif['Orientation'] ?? 1));
        if ($cover) {
            $preview = $this->renderer->coverCanvas($preview);
        }
        $this->renderer->apply($preview, $watermark);
        $temp = tempnam(dirname($destination), '.preview-');
        abort_unless($temp !== false, 503);
        try {
            abort_unless(imagejpeg($preview, $temp, 88) && chmod($temp, 0600) && rename($temp, $destination), 503);
        } finally {
            unset($preview);
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
