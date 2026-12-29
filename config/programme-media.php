<?php

return [
    // Local development remains isolated. Production uses the existing private
    // event disks and still requires explicit activation after storage checks.
    'uploads_enabled' => env('PROGRAMME_PHOTO_UPLOADS_ENABLED', in_array(env('APP_ENV'), ['local', 'testing'], true)),
    'competition_disk' => env('PROGRAMME_COMPETITION_PHOTO_DISK', in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'local' : 's3_competitions'),
    'concert_disk' => env('PROGRAMME_CONCERT_PHOTO_DISK', in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'local' : 's3_concerts'),
    'max_image_pixels' => 60000000,
];
