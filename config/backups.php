<?php

return [
    'database' => [
        'provider' => env('DATABASE_BACKUP_PROVIDER', 'application'),
        'enabled' => (bool) env('DATABASE_BACKUP_ENABLED', false),
        'disk' => env('DATABASE_BACKUP_DISK', 'local'),
        'prefix' => env('DATABASE_BACKUP_PREFIX', 'backups/database'),
        'directory' => env('DATABASE_BACKUP_DIRECTORY', 'backups/database'),
        'retention_days' => (int) env('DATABASE_BACKUP_RETENTION_DAYS', 30),
        'dump_binary' => env('DATABASE_BACKUP_DUMP_BINARY', 'mysqldump'),
        'timeout_seconds' => (int) env('DATABASE_BACKUP_TIMEOUT_SECONDS', 900),
        'schedule_time' => env('DATABASE_BACKUP_SCHEDULE_TIME', '02:00'),
    ],
];
