<?php

return [
    'enabled' => (bool) env('UPLOAD_GUARDDUTY_ENABLED', false),
    'plan_arn' => env('UPLOAD_GUARDDUTY_PLAN_ARN'),
    'queue_url' => env('UPLOAD_GUARDDUTY_QUEUE_URL'),
];
