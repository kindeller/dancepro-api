<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Allowed Download Disks
    |--------------------------------------------------------------------------
    |
    | Client-submitted storage keys may only be resolved against disks listed
    | here. Keep this list narrow and add future bounded-context disks
    | deliberately.
    |
    */

    'allowed_disks' => array_filter(array_map(
        'trim',
        explode(',', env('DOWNLOAD_ALLOWED_DISKS', 's3_competitions,s3_concerts,s3_concerts_legacy')),
    )),

    'default_disk' => env('DOWNLOAD_DEFAULT_DISK', 's3_competitions'),

    'signed_url_ttl_minutes' => (int) env('DOWNLOAD_SIGNED_URL_TTL_MINUTES', 5),

    'access_retention_days' => (int) env('DOWNLOAD_ACCESS_RETENTION_DAYS', 180),

    // Viewer paths may map to different private origins. These prefixes include
    // any disk root unless CloudFront's origin path already supplies it.
    'cloudfront_disk_paths' => [
        's3' => env('DOWNLOAD_CLOUDFRONT_DEFAULT_PATH', env('AWS_ROOT', '')),
        's3_competitions' => env('DOWNLOAD_CLOUDFRONT_COMPETITIONS_PATH', env('AWS_COMPETITIONS_ROOT', '')),
        's3_concerts' => env('DOWNLOAD_CLOUDFRONT_CONCERTS_PATH', env('AWS_CONCERT_ROOT', '')),
        's3_concerts_legacy' => env('DOWNLOAD_CLOUDFRONT_LEGACY_PATH', env('AWS_CONCERT_LEGACY_ROOT', '')),
    ],

    'cloudfront' => [
        'domain' => env('DOWNLOAD_CLOUDFRONT_DOMAIN'),
        'key_pair_id' => env('DOWNLOAD_CLOUDFRONT_KEY_PAIR_ID'),
        'private_key' => env('DOWNLOAD_CLOUDFRONT_PRIVATE_KEY'),
        'private_key_path' => env('DOWNLOAD_CLOUDFRONT_PRIVATE_KEY_PATH'),
    ],
];
