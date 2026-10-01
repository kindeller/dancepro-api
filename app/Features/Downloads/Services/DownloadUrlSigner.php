<?php

namespace App\Features\Downloads\Services;

use App\Features\Downloads\Models\DownloadLink;
use Aws\CloudFront\UrlSigner;
use Illuminate\Support\Facades\Storage;

class DownloadUrlSigner
{
    public function signedUrl(DownloadLink $downloadLink): string
    {
        $expiresAt = now()->addMinutes((int) config('downloads.signed_url_ttl_minutes', 5));

        if ($this->hasCloudFrontConfiguration()) {
            return $this->cloudFrontSignedUrl($downloadLink, $expiresAt->getTimestamp());
        }

        return Storage::disk($downloadLink->storage_disk)->temporaryUrl(
            $downloadLink->storage_key,
            $expiresAt,
            [
                'ResponseContentDisposition' => $this->contentDisposition($downloadLink),
            ],
        );
    }

    private function hasCloudFrontConfiguration(): bool
    {
        return ! app()->environment('local')
            && filled(config('downloads.cloudfront.domain'))
            && filled(config('downloads.cloudfront.key_pair_id'))
            && filled($this->privateKey());
    }

    private function cloudFrontSignedUrl(DownloadLink $downloadLink, int $expiresAt): string
    {
        $prefix = config('downloads.cloudfront_disk_paths.'.$downloadLink->storage_disk, config('filesystems.disks.'.$downloadLink->storage_disk.'.root', ''));
        $key = trim((string) $prefix, '/');
        $key = ($key !== '' ? $key.'/' : '').ltrim($downloadLink->storage_key, '/');
        $resourceUrl = sprintf(
            'https://%s/%s',
            trim((string) config('downloads.cloudfront.domain'), '/'),
            implode('/', array_map('rawurlencode', explode('/', $key))),
        );

        return (new UrlSigner(
            (string) config('downloads.cloudfront.key_pair_id'),
            (string) $this->privateKey(),
        ))->getSignedUrl($resourceUrl, $expiresAt);
    }

    private function contentDisposition(DownloadLink $downloadLink): string
    {
        $filename = $downloadLink->original_filename ?: basename($downloadLink->storage_key);
        $fallback = str_replace(['"', '\\', "\r", "\n"], '', $filename);

        return sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            $fallback,
            rawurlencode($filename),
        );
    }

    private function privateKey(): ?string
    {
        $privateKey = config('downloads.cloudfront.private_key');

        if (filled($privateKey)) {
            return str_replace('\n', "\n", (string) $privateKey);
        }

        $path = config('downloads.cloudfront.private_key_path');

        if (! filled($path) || ! is_readable($path)) {
            return null;
        }

        return file_get_contents($path) ?: null;
    }
}
