<?php

namespace App\Features\Customers\Services;

use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Services\StoredGalleryCover;
use App\Features\Programmes\Models\ProgrammePhotoFile;
use App\Features\Programmes\Models\ProgrammePhotoGallery;
use App\Features\Programmes\Services\ProgrammePhotoPreview;
use App\Features\Scheduling\Models\SchedulingEvent;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchasedPhotoThumbnail
{
    /** The caller must resolve the asset from the customer's authorised album first. */
    public function response(MediaAsset $asset, string $size = 'thumbnail'): StreamedResponse
    {
        abort_unless(in_array($size, ['thumbnail', 'cover'], true), 404);
        $fileUuid = $asset->metadata['programme_photo_file_uuid'] ?? null;
        $file = $fileUuid ? ProgrammePhotoFile::where('uuid', $fileUuid)
            ->where('storage_disk', $asset->storage_disk)->where('storage_key', $asset->storage_key)
            ->where('status', 'verified')->whereNotNull('verified_at')->first() : null;
        $diskName = $asset->thumbnail_storage_disk;
        $key = $asset->thumbnail_storage_key;
        if ($file) {
            $event = SchedulingEvent::find(ProgrammePhotoGallery::whereKey($file->programme_photo_gallery_id)->value('scheduling_event_id'));
            $key = app(ProgrammePhotoPreview::class)->key($file, $size, $event);
            $diskName = config('durable-storage.disks.derivatives');
        } elseif ($asset->media_type->value === 'photo' && $asset->mime_type === 'image/jpeg'
            && ($size === 'cover' || ! $diskName || ! $key || ! Storage::disk($diskName)->exists($key) || isset($asset->metadata['sha256']))) {
            $key = app(ConcertPhotoPreview::class)->key($asset, $size);
            $diskName = config('durable-storage.disks.derivatives');
        } elseif ($size === 'cover') {
            // Non-programme branding/legacy formats still need their own cover.
            return app(StoredGalleryCover::class)->response($asset->storage_disk, $asset->storage_key, (string) $asset->updated_at);
        } elseif (! $diskName || ! $key || ! Storage::disk($diskName)->exists($key)) {
            abort(404); // Never fall back to a clean original for a thumbnail.
        }
        if ($size === 'thumbnail' && $asset->exists
            && ($asset->thumbnail_storage_disk !== $diskName || $asset->thumbnail_storage_key !== $key)) {
            $asset->update(['thumbnail_storage_disk' => $diskName, 'thumbnail_storage_key' => $key]);
        }

        return Storage::disk($diskName)->response($key, null, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
