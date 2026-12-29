<?php

namespace App\Features\Customers\Services;

use App\Features\Concerts\Services\ConcertStoredFiles;
use App\Features\Concerts\Support\ConcertMediaPath;
use App\Features\Media\Models\MediaAsset;
use App\Features\Media\Support\MediaUploadStatus;
use Illuminate\Support\Facades\Storage;

class CustomerMobileVideoVersion
{
    public function __construct(private readonly ConcertMediaPath $paths, private readonly ConcertStoredFiles $files) {}

    /** Resolve only the verified complete smaller MP4, never an original or HLS fragment. */
    public function resolve(MediaAsset $asset): array
    {
        abort_unless($asset->media_type->value === 'video' && $asset->verified_at !== null, 404, 'A verified mobile version is not available.');
        $key = $this->paths->fallbackVideo($asset);
        abort_if($key === $asset->storage_key, 404, 'A separate mobile version is not available.');
        $file = null;
        $uploadUuid = null;
        foreach ($asset->uploads()->where('status', MediaUploadStatus::Completed)->where('storage_disk', $asset->storage_disk)->orderByDesc('id')->get() as $upload) {
            $file = collect($upload->files ?? [])->first(fn ($file) => ($file['relative_path'] ?? null) === 'stream/fallback.mp4' && ($file['storage_key'] ?? null) === $key);
            if ($file) {
                $uploadUuid = $upload->uuid;
                break;
            }
        }
        $checksum = $file['checksum_sha256'] ?? null;
        $size = (int) ($file['size_bytes'] ?? 0);
        abort_unless(is_string($checksum) && strlen((string) base64_decode($checksum, true)) === 32 && $size > 0 && ($file['content_type'] ?? null) === 'video/mp4', 404, 'A verified mobile version is not available.');
        $this->ensureAllowed($asset->storage_disk);
        $disk = Storage::disk($asset->storage_disk);
        abort_unless($disk->exists($key) && $disk->size($key) === $size, 404, 'The mobile version is not available.');

        return ['kind' => 'mobile_mp4', 'version' => hash('sha256', $asset->uuid.'|'.$uploadUuid.'|'.$checksum.'|'.$size),
            'checksum_sha256' => $checksum, 'size_bytes' => $size, 'mime_type' => 'video/mp4',
            'disk' => $asset->storage_disk, 'key' => $key];
    }

    public function content(array $version, bool $download = false)
    {
        $this->ensureAllowed($version['disk']);
        if (config('filesystems.disks.'.$version['disk'].'.driver') === 'local') {
            if ($download) {
                return response()->download(Storage::disk($version['disk'])->path($version['key']), 'dancepro-mobile-video.mp4', ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);
            }

            return response()->file(Storage::disk($version['disk'])->path($version['key']), ['Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store']);
        }

        $url = $version['disk'] === config('media.competition_disk')
            ? Storage::disk($version['disk'])->temporaryUrl($version['key'], now()->addMinutes(15),
                $download ? ['ResponseContentType' => 'video/mp4', 'ResponseContentDisposition' => 'attachment; filename="dancepro-mobile-video.mp4"'] : ['ResponseContentType' => 'video/mp4'])
            : $this->files->temporaryUrl($version['disk'], $version['key'], $download ? 'dancepro-mobile-video.mp4' : null);

        return redirect()->away($url)->header('Cache-Control', 'private, no-store');
    }

    private function ensureAllowed(string $disk): void
    {
        if ($disk === config('media.competition_disk') && $disk !== 'public') {
            $driver = config('filesystems.disks.'.$disk.'.driver');
            abort_unless(($driver === 'local' && app()->environment(['local', 'testing']))
                || ($driver === 's3' && config('filesystems.disks.'.$disk.'.visibility', 'private') === 'private'), 503);

            return;
        }
        $this->files->ensureAllowed($disk);
    }
}
