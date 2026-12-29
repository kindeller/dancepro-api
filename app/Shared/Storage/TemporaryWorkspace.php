<?php

namespace App\Shared\Storage;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Local scratch space only. Never persist these paths in application records. */
final class TemporaryWorkspace
{
    public function run(callable $operation): mixed
    {
        $directory = rtrim(config('durable-storage.temporary_directory'), '/').'/'.Str::uuid();
        File::ensureDirectoryExists($directory, 0700, true);
        try {
            return $operation($directory, $this);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function download(string $disk, string $key, string $destination, ?int $maxBytes = null): int
    {
        $input = Storage::disk($disk)->readStream($key);
        $output = null;
        try {
            $output = fopen($destination, 'xb');
            if (! is_resource($input) || ! is_resource($output)) {
                throw new RuntimeException('Unable to materialise a stored file for processing.');
            }
            $copied = stream_copy_to_stream($input, $output, $maxBytes === null ? null : $maxBytes + 1);
            if ($copied === false || ($maxBytes !== null && $copied > $maxBytes)) {
                throw new RuntimeException('Stored file could not be copied within the processing limit.');
            }

            return $copied;
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
        }
    }

    public function upload(string $source, string $disk, string $key): void
    {
        $stream = fopen($source, 'rb');
        try {
            if (! is_resource($stream) || ! Storage::disk($disk)->put($key, $stream)) {
                throw new RuntimeException('Unable to persist a processed file.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
