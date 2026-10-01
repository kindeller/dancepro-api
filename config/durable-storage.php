<?php

return [
    // Keep local defaults compatible with existing development records. Production
    // must explicitly select S3; production:validate enforces every responsibility.
    'disks' => [
        'originals' => env('PHOTO_ORIGINAL_DISK', env('DURABLE_STORAGE_DISK', 'local')),
        'derivatives' => env('MEDIA_DERIVATIVE_DISK', env('DURABLE_STORAGE_DISK', 'local')),
        'watermarks' => env('MEDIA_WATERMARK_DISK', env('DURABLE_STORAGE_DISK', 'local')),
        'publicity' => env('PUBLICITY_STORAGE_DISK', env('DURABLE_STORAGE_DISK', 'local')),
        'attachments' => env('CONVERSATION_ATTACHMENT_DISK', env('DURABLE_STORAGE_DISK', 'local')),
        'archives' => env('CUSTOMER_ARCHIVE_DISK', env('DURABLE_STORAGE_DISK', 'local')),
    ],
    'temporary_directory' => env('MEDIA_TEMPORARY_DIRECTORY', storage_path('framework/media-processing')),
    'archive_queue_threshold_bytes' => (int) env('CUSTOMER_ARCHIVE_QUEUE_THRESHOLD_BYTES', 52428800),
];
