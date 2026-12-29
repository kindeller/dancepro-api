<?php

namespace App\Features\Deployment\Services;

class MediaRuntimeCapabilities
{
    /** @return list<string> */
    public function errors(): array
    {
        $errors = [];
        $imageSupport = function_exists('gd_info') ? gd_info() : [];
        foreach (['JPEG Support', 'PNG Support', 'WebP Support'] as $format) {
            if (! ($imageSupport[$format] ?? false)) {
                $errors[] = "The PHP runtime requires GD with {$format} for media previews.";
            }
        }
        if (! function_exists('exif_read_data')) {
            $errors[] = 'The PHP runtime requires EXIF support for photo orientation.';
        }
        if (! class_exists(\ZipArchive::class)) {
            $errors[] = 'The PHP runtime requires ZipArchive for gallery downloads.';
        }

        return $errors;
    }
}
