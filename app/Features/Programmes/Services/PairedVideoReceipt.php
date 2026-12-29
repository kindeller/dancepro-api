<?php

namespace App\Features\Programmes\Services;

use App\Features\Media\Models\MediaAsset;
use App\Features\Programmes\Models\CompetitionVideoFile;
use App\Features\Programmes\Models\ConcertVideoBatch;
use App\Features\Programmes\Models\ConcertVideoFile;
use Ramsey\Uuid\Uuid;

final class PairedVideoReceipt
{
    public static function collectionUuid(ConcertVideoBatch $batch): ?string
    {
        return $batch->paired_manifest ? Uuid::uuid5($batch->uuid, 'customer-concert')->toString() : null;
    }

    public static function assetUuid(ConcertVideoFile|CompetitionVideoFile $file): ?string
    {
        if ($file instanceof ConcertVideoFile) {
            return $file->paired_upload['asset_uuid'] ?? null;
        }

        return Uuid::uuid5($file->uuid, 'customer-video')->toString();
    }

    public static function saveState(ConcertVideoFile|CompetitionVideoFile $file, array $pair): void
    {
        $file->paired_upload = $pair;
        if ($pair['original']['verified'] && $pair['mobile']['verified']) {
            $file->verified_at = now();
            if ($file instanceof CompetitionVideoFile) {
                $file->status = 'verified';
            }
        }
        $file->save();
    }

    public static function record(ConcertVideoFile|CompetitionVideoFile $file, MediaAsset $asset, int $actor): void
    {
        $pair = $file->paired_upload;
        if (! $pair) {
            return;
        }

        $mobile = $pair['mobile'];
        abort_unless($pair['original']['verified'] && $mobile['verified'] && $asset->uuid === $pair['asset_uuid'], 409);
        if ($file instanceof CompetitionVideoFile && $pair['prefix'] !== $asset->collection->uuid) {
            $asset->update(['metadata' => [...$asset->metadata, 'paired_mobile_prefix' => $pair['prefix']]]);
        }
        $asset->uploads()->create([
            'uuid' => $mobile['uuid'], 'user_id' => $actor, 'kind' => isset($mobile['upload_id']) ? 'multipart' : 'single_batch',
            'status' => 'completed', 'completed_at' => now(), 'storage_disk' => $file->storage_disk,
            'files' => [[
                'relative_path' => 'stream/fallback.mp4', 'storage_key' => $mobile['key'], 'content_type' => 'video/mp4',
                'size_bytes' => $mobile['byte_count'], 'checksum_sha256' => base64_encode(hex2bin($mobile['sha256'])),
            ]],
        ]);
    }
}
