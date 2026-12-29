<?php

return [
    'mobile_token_expiration' => (int) env('MOBILE_TOKEN_EXPIRATION', 10080),
    'idempotency_retention_hours' => (int) env('API_IDEMPOTENCY_RETENTION_HOURS', 24),

    'support_access' => [
        'require_reason' => (bool) env('SUPPORT_ACCESS_REQUIRE_REASON', false),
    ],

    'two_factor' => [
        // Keep missing values distinct from an explicit false for private test validation.
        'enabled' => env('TWO_FACTOR_ENABLED'),
        'enforced' => env('TWO_FACTOR_ENFORCED'),
        'issuer' => env('TWO_FACTOR_ISSUER', 'DancePro Crew'),
    ],

    'content_security_policy' => [
        'enabled' => (bool) env('CSP_ENABLED', true),
        'report_only' => (bool) env('CSP_REPORT_ONLY', true),
    ],
];
