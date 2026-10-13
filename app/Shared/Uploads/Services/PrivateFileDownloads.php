<?php

namespace App\Shared\Uploads\Services;

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class PrivateFileDownloads
{
    public function respond(string $diskName, string $key, string $name, ?string $mime = null): Response
    {
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($key), 404);
        if ($disk instanceof AwsS3V3Adapter) {
            return redirect()->away($disk->temporaryUrl($key, now()->addMinutes(5), [
                'ResponseContentDisposition' => HeaderUtils::makeDisposition('attachment', $name, 'download'),
                'ResponseContentType' => $mime ?: 'application/octet-stream',
            ]))->withHeaders(['Cache-Control' => 'private, no-store']);
        }

        return $disk->download($key, $name, ['Content-Type' => $mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
