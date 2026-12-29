<?php

namespace App\Features\Media\Services;

use GdImage;

class PhotoOrientation
{
    public function apply(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }
        $angle = match ($orientation) {
            3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0
        };

        return $angle ? imagerotate($image, $angle, 0) : $image;
    }
}
