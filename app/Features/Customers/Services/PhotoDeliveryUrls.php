<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Models\Concert;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Services\MediaWatermarks;
use App\Features\Scheduling\Models\SchedulingEvent;

/** Versioned protected URLs refresh phone widgets only when image pixels can change. */
class PhotoDeliveryUrls
{
    private array $fingerprints = [];

    public function __construct(private readonly MediaWatermarks $watermarks) {}

    public function version(SchedulingEvent|Concert $event, string $uuid, string $size, ?MediaAsset $asset = null): string
    {
        $key = $size === 'cover' ? 'cover' : ($event instanceof SchedulingEvent ? 'competition:'.$event->uuid : 'concert:'.$asset?->media_collection_id);
        if (! isset($this->fingerprints[$key])) {
            $watermark = $size === 'cover' ? $this->watermarks->galleryCover()
                : ($event instanceof SchedulingEvent ? $this->watermarks->competition($event) : $this->watermarks->concert($asset->collection));
            $this->fingerprints[$key] = $watermark['fingerprint'];
        }

        return hash('sha256', 'photo-delivery-v1:'.$uuid.':'.$size.':'.$this->fingerprints[$key].':gd88:imageio0.65');
    }

    public function competition(SchedulingEvent $event, string $uuid, string $size): string
    {
        return route('api.v1.customer.competitions.image', ['schedulingEvent' => $event, 'photo' => $uuid, 'size' => $size,
            'v' => $this->version($event, $uuid, $size)]);
    }

    public function concert(Concert $concert, MediaAsset $asset, string $size): string
    {
        return route('api.v1.customer.concerts.photos.image', ['concert' => $concert, 'asset' => $asset->uuid, 'size' => $size,
            'v' => $this->version($concert, $asset->uuid, $size, $asset)]);
    }

    public function library(string $kind, SchedulingEvent|Concert $event, MediaAsset $asset, string $size): string
    {
        if ($asset->media_type->value !== 'photo') {
            return route('api.v1.customer.library.thumbnail', ['kind' => $kind, 'event' => $event->uuid, 'asset' => $asset->uuid]);
        }

        return route('api.v1.customer.library.thumbnail', ['kind' => $kind, 'event' => $event->uuid, 'asset' => $asset->uuid,
            'size' => $size, 'v' => $this->version($event, $asset->uuid, $size, $asset)]);
    }
}
