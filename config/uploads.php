<?php

return [
    /* Public logos and reference images must use durable shared storage in production. */
    'public_disk' => env('PUBLIC_UPLOAD_DISK', env('CONTACT_DIRECTORY_LOGO_DISK', 'public')),
    // Enable only after private S3, CORS and the background scanner are configured.
    'direct_enabled' => (bool) env('DIRECT_UPLOADS_ENABLED', false),
];
