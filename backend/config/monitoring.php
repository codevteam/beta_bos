<?php

return [
    'queue_backlog_threshold' => (int) env('MONITORING_QUEUE_BACKLOG_THRESHOLD', 100),
    'stale_payment_minutes' => (int) env('MONITORING_STALE_PAYMENT_MINUTES', 15),
    'backup_max_age_hours' => [
        'postgres' => (int) env('MONITORING_POSTGRES_BACKUP_MAX_AGE_HOURS', 26),
        'redis' => (int) env('MONITORING_REDIS_BACKUP_MAX_AGE_HOURS', 192),
        'media' => (int) env('MONITORING_MEDIA_BACKUP_MAX_AGE_HOURS', 192),
    ],
    'backup_directories' => [
        'postgres' => env('MONITORING_BACKUP_POSTGRES_DIR'),
        'redis' => env('MONITORING_BACKUP_REDIS_DIR'),
        'media' => env('MONITORING_BACKUP_MEDIA_DIR'),
    ],
];
