<?php

namespace App\Features\Programmes\Actions;

use Illuminate\Support\Facades\Storage;

class ReceiveLocalPairedVideo
{
    public function execute(array $signed, mixed $input): void
    {
        $disk = $signed['disk'];
        abort_unless(app()->environment(['local', 'testing']) && config("filesystems.disks.$disk.driver") === 'local'
            && in_array($disk, [config('media.upload_disk'), config('media.competition_disk')], true), 403);
        $storage = Storage::disk($disk);
        $key = $signed['key'];
        $size = (int) $signed['size'];
        abort_if($storage->exists($key), 409);
        $storage->makeDirectory(dirname($key));
        $path = $storage->path($key);
        $temp = tempnam(dirname($path), '.video-');
        try {
            $output = fopen($temp, 'wb');
            try {
                $written = stream_copy_to_stream($input, $output, $size + 1);
            } finally {
                fclose($output);
            }
            abort_unless($written === $size && hash_equals($signed['sha'], hash_file('sha256', $temp)), 422, 'Video verification failed.');
            abort_unless(@link($temp, $path), 409, 'Could not reserve a new video file.');
        } finally {
            unlink($temp);
        }
    }
}
