<?php

namespace App\Features\Customers\Services;

use App\Features\Customers\Jobs\BuildCustomerMediaArchive;
use App\Features\Customers\Models\CustomerMediaArchive;
use App\Features\Media\Models\MediaAsset;
use App\Features\Payments\Services\CustomerMediaNotifications;
use App\Models\User;
use App\Shared\Storage\TemporaryWorkspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class CustomerMediaArchives
{
    public function archive(User $user, string $kind, string $eventUuid, string $title, Collection $assets, int $maxSourceBytes = 995_000_000): CustomerMediaArchive
    {
        abort_if($assets->isEmpty() || ($kind !== 'order' && $assets->count() < 2), 404);
        [$fingerprint, $scope, $ownerId] = $this->identity($user, $kind, $assets);
        if ($existing = $this->existing($kind, $eventUuid, $fingerprint, $scope, $ownerId)) {
            return $existing;
        }

        $uuid = (string) Str::uuid();
        $filename = Str::slug($title) ?: 'dancepro-media';
        $filename .= '.zip';
        $key = "customer-media-archives/{$uuid}.zip";
        $disk = config('durable-storage.disks.archives');
        app(TemporaryWorkspace::class)->run(function (string $directory, TemporaryWorkspace $workspace) use ($assets, $disk, $key, $kind, $maxSourceBytes): void {
            $zipPath = $directory.'/archive.zip';
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the media archive.');
            }
            $closed = false;
            try {
                $usedNames = [];
                foreach ($assets as $index => $asset) {
                    $assetPath = $directory.'/asset-'.$index;
                    $maxSourceBytes -= $workspace->download($asset->storage_disk, $asset->storage_key, $assetPath, $maxSourceBytes);
                    $name = $this->uniqueName($asset, $usedNames);
                    if (! $zip->addFile($assetPath, $name) || ($kind === 'order' && ! $zip->setCompressionName($name, ZipArchive::CM_STORE))) {
                        throw new RuntimeException('Could not add a purchased file to the archive.');
                    }
                }
                if (! $zip->close()) {
                    throw new RuntimeException('Could not finish the media archive.');
                }
                $closed = true;
                if ($kind === 'order' && filesize($zipPath) > 1_000_000_000) {
                    throw new RuntimeException('This ZIP exceeds the 1 GB limit.');
                }
                $workspace->upload($zipPath, $disk, $key);
            } finally {
                if (! $closed) {
                    $zip->close();
                }
            }
        });

        $archive = CustomerMediaArchive::query()->updateOrCreate([
            'scope' => $scope, 'kind' => $kind, 'event_uuid' => $eventUuid, 'fingerprint' => $fingerprint,
            'user_id' => $ownerId,
        ], [
            'uuid' => $uuid, 'storage_disk' => $disk, 'storage_key' => $key, 'filename' => $filename,
            'asset_count' => $assets->count(), 'source_bytes' => (int) $assets->sum('size_bytes'),
            'archive_bytes' => Storage::disk($disk)->size($key),
            'expires_at' => now()->addDays($scope === 'shared' ? 30 : 2),
        ]);
        if ($kind !== 'order') {
            app(CustomerMediaNotifications::class)->zipReady($user, $archive, $title,
                route('customer.media.library.show', ['kind' => $kind, 'event' => $eventUuid]), $archive->uuid);
        }

        return $archive;
    }

    /** Authorise all assets before calling; re-authorise on each later download request. */
    public function request(User $user, string $kind, string $eventUuid, string $title, Collection $assets): ?CustomerMediaArchive
    {
        abort_if($assets->count() < 2, 404);
        [$fingerprint, $scope, $ownerId] = $this->identity($user, $kind, $assets);
        if ($existing = $this->existing($kind, $eventUuid, $fingerprint, $scope, $ownerId)) {
            return $existing;
        }
        if ($assets->sum('size_bytes') < config('durable-storage.archive_queue_threshold_bytes')) {
            return $this->archive($user, $kind, $eventUuid, $title, $assets);
        }
        $lock = 'media-archive:'.hash('sha256', implode('|', [$kind, $eventUuid, $fingerprint, $scope, $ownerId]));
        if (Cache::add($lock, true, now()->addMinutes(30))) {
            try {
                BuildCustomerMediaArchive::dispatch($user->id, $kind, $eventUuid, $title,
                    $assets->map(fn (MediaAsset $asset) => $asset->getAttributes())->all(), $lock)->afterCommit();
            } catch (\Throwable $exception) {
                Cache::forget($lock);
                throw $exception;
            }
        }

        return null;
    }

    private function identity(User $user, string $kind, Collection $assets): array
    {
        $fingerprint = hash('sha256', $assets->sortBy('id')->map(fn (MediaAsset $asset): string => implode('|', [
            $asset->id, $asset->storage_disk, $asset->storage_key, $asset->size_bytes, $asset->updated_at?->getTimestamp(),
        ]))->implode("\n"));
        $scope = $kind === 'competition' ? 'shared' : 'customer';

        return [$fingerprint, $scope, $scope === 'customer' ? $user->id : null];
    }

    private function existing(string $kind, string $eventUuid, string $fingerprint, string $scope, ?int $ownerId): ?CustomerMediaArchive
    {
        $archive = CustomerMediaArchive::query()->where([
            'scope' => $scope, 'kind' => $kind, 'event_uuid' => $eventUuid, 'fingerprint' => $fingerprint,
            'user_id' => $ownerId,
        ])->where('expires_at', '>', now())->first();

        return $archive && Storage::disk($archive->storage_disk)->exists($archive->storage_key) ? $archive : null;
    }

    private function uniqueName(MediaAsset $asset, array &$used): string
    {
        $original = basename($asset->original_filename ?: $asset->display_name ?: "media-{$asset->uuid}");
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '', $original) ?: "media-{$asset->uuid}";
        $base = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $candidate = $name;
        $suffix = 2;
        while (isset($used[strtolower($candidate)])) {
            $candidate = $base.'-'.$suffix++.($extension ? '.'.$extension : '');
        }
        $used[strtolower($candidate)] = true;

        return $candidate;
    }
}
