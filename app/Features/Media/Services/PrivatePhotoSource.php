<?php

namespace App\Features\Media\Services;

use App\Shared\Storage\TemporaryWorkspace;
use Closure;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Stage remote originals privately for image libraries that require a file path. */
class PrivatePhotoSource
{
    public function withPath(string $diskName, string $key, Closure $callback): mixed
    {
        abort_unless(Storage::disk($diskName)->exists($key), 404);

        return app(TemporaryWorkspace::class)->run(function (string $directory, TemporaryWorkspace $workspace) use ($diskName, $key, $callback) {
            $path = $directory.'/original.jpg';
            try {
                $copied = $workspace->download($diskName, $key, $path, (int) config('media.max_single_upload_bytes'));
            } catch (RuntimeException) {
                abort(503, 'Unable to stage the original within the processing limit.');
            }
            abort_unless($copied > 0 && chmod($path, 0600), 503, 'Unable to prepare photo preview.');

            return $callback($path);
        });
    }
}
