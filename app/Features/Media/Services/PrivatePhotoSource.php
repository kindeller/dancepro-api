<?php

namespace App\Features\Media\Services;

use Closure;
use Illuminate\Support\Facades\Storage;

/** Stage remote originals privately for image libraries that require a file path. */
class PrivatePhotoSource
{
    public function withPath(string $diskName, string $key, Closure $callback): mixed
    {
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($key), 404);
        if (config("filesystems.disks.{$diskName}.driver") === 'local') {
            return $callback($disk->path($key));
        }

        $path = tempnam(sys_get_temp_dir(), 'dancepro-photo-');
        abort_unless($path !== false, 503, 'Unable to prepare photo preview.');
        $input = null;
        $output = null;
        try {
            abort_unless(chmod($path, 0600), 503);
            $input = $disk->readStream($key);
            $output = fopen($path, 'wb');
            abort_unless(is_resource($input) && is_resource($output), 503);
            // Bound staging even if a remote object is unexpectedly large.
            $limit = (int) config('media.max_single_upload_bytes');
            $copied = stream_copy_to_stream($input, $output, $limit + 1);
            abort_unless($copied !== false && $copied > 0 && $copied <= $limit, 503,
                'Photo preview exceeds the processing size limit.');
            fclose($output);
            $output = null;

            return $callback($path);
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
