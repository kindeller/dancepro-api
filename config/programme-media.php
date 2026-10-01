<?php

return [
    // Programme originals and derivatives use the configured durable disks.
    // Production activation still requires an explicit opt-in after file cutover.
    'uploads_enabled' => env('PROGRAMME_PHOTO_UPLOADS_ENABLED', in_array(env('APP_ENV'), ['local', 'testing'], true)),
    'max_image_pixels' => 60000000,
];
