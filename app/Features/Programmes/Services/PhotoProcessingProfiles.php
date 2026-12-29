<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Models\MediaCollection;
use App\Features\Media\Services\MediaWatermarkRenderer;
use App\Features\Media\Services\MediaWatermarks;
use App\Features\Programmes\Models\PreparedPhotoPackage;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Scheduling\Models\SchedulingEvent;

class PhotoProcessingProfiles
{
    public function __construct(private readonly MediaWatermarks $watermarks, private readonly MediaWatermarkRenderer $renderer) {}

    public function watermark(SchedulingEvent $event, ProgrammePhotoFile $file): array
    {
        if ($event->event_type->value === 'competition') {
            return $this->watermarks->competition($event);
        }
        $event->loadMissing('concertBookingItem.concert');
        $collection = $event->concertBookingItem?->concert?->mediaCollections()
            ->where('media_type', 'photo')->where('metadata->item_uuid', $file->contribution->item_uuid)->first();
        if (! $collection) {
            $collection = new MediaCollection;
            $collection->setRelation('watermark', null);
        }

        return $this->watermarks->concert($collection);
    }

    public function version(array $watermark): string
    {
        return hash('sha256', 'native-jpeg-photo-v1:'.$watermark['fingerprint'].':'
            .$this->watermarks->galleryCover()['fingerprint'].':1600:480:600:gd88:imageio0.65');
    }

    public function describe(SchedulingEvent $event, ProgrammePhotoFile $file): array
    {
        $watermark = $this->watermark($event, $file);
        $cover = $this->watermarks->galleryCover();
        $version = $this->version($watermark);
        $package = PreparedPhotoPackage::where('programme_photo_file_id', $file->id)->where('profile', $version)->first();
        $path = '/api/staff/events/'.$event->uuid.'/programme/photo-files/'.$file->uuid.'/processing-artwork/';

        return [
            'schema_version' => 1, 'profile' => $version,
            'event_uuid' => $event->uuid, 'item_uuid' => $file->contribution->item_uuid,
            'role_uuid' => $file->contribution->role->uuid,
            'can_prepare_cover' => str_ends_with($file->contribution->role->code, '-p1'),
            'required_cover' => $package ? collect($package->variants)->contains('kind', 'cover') : null,
            'jpeg_quality' => 88, 'imageio_quality' => 0.65, 'preview_edge' => 1600, 'thumbnail_edge' => 480, 'cover_edge' => 600,
            'watermark' => $this->recipe($watermark, $path.'preview'),
            'cover_watermark' => $this->recipe($cover, $path.'cover'),
        ];
    }

    private function recipe(array $watermark, string $path): array
    {
        return ['mode' => $watermark['mode'] === 'image' ? 'image' : 'tile',
            'fingerprint' => $watermark['fingerprint'], 'artwork_sha256' => hash('sha256', $this->artwork($watermark)),
            'artwork_path' => $path, 'width_ratio' => $watermark['width_ratio'] ?? null];
    }

    public function artwork(array $watermark): string
    {
        if ($watermark['mode'] === 'image') {
            $bytes = $watermark['bytes'] ?? file_get_contents($watermark['path']);
            abort_unless(is_string($bytes), 503, 'Watermark artwork is unavailable.');

            return $bytes;
        }
        // Rasterise the existing GD text watermark once. The Mac repeats this exact
        // transparent 240x100 tile, avoiding a second font/rendering definition.
        $tile = $this->renderer->textTile($watermark['text']);
        ob_start();
        imagepng($tile);
        $bytes = ob_get_clean();
        unset($tile);
        abort_unless(is_string($bytes), 503);

        return $bytes;
    }
}
