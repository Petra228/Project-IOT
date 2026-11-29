<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Access & Registration
    |--------------------------------------------------------------------------
    */

    'public_read' => (bool) env('AEROMONITOR_PUBLIC_READ', false),

    'registration_enabled' => (bool) env('AEROMONITOR_REGISTRATION_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Retention & Timing Defaults (PRD §5.5)
    |--------------------------------------------------------------------------
    */

    // 0 means retain historical telemetry for as long as the ThingSpeak channel remains available.
    'retention_days' => (int) env('AEROMONITOR_RETENTION_DAYS', 0),

    'backup_retention_count' => 7,

    'command_retention_days' => 30,

    'command_expiry_minutes' => 10,

    'http_timeout' => 8,

    'poll_interval_seconds' => 15,

    'poll_backoff_max_multiplier' => 5,

    'sync_freshness_seconds' => 15,

    'default_publish_interval' => 60,

    'min_publish_interval' => 20,

    'max_publish_interval' => 3600,

    'offline_multiplier' => 3,

    'offline_min_seconds' => 120,

    'warmup_seconds' => 180,

    'calibration_window_minutes' => 15,

    'calibration_min_readings' => 5,

    'calibration_due_days' => 30,

    'history_default_days' => 7,

    'history_per_page' => 24,

    'alerts_per_page' => 10,

    'notifications_limit' => 20,

    'thingspeak_daily_budget' => 8200,

    /*
    |--------------------------------------------------------------------------
    | Preferences & Localization (PRD §5.6)
    |--------------------------------------------------------------------------
    */

    'allowed_timezones' => [
        'Asia/Jakarta',
        'Asia/Makassar',
        'Asia/Jayapura',
        'UTC',
    ],

    'timezone_labels' => [
        'Asia/Jakarta' => 'Asia/Jakarta (WIB, +07:00)',
        'Asia/Makassar' => 'Asia/Makassar (WITA, +08:00)',
        'Asia/Jayapura' => 'Asia/Jayapura (WIT, +09:00)',
        'UTC' => 'UTC (+00:00)',
    ],

    'allowed_date_formats' => [
        'DD/MM/YYYY',
        'MM/DD/YYYY',
        'YYYY-MM-DD',
    ],

    'default_timezone' => 'Asia/Jakarta',

    'default_date_format' => 'DD/MM/YYYY',

    'default_temperature_unit' => 'c',

    /*
    |--------------------------------------------------------------------------
    | Sensor Thresholds (PRD §5.1–5.3, °C internal)
    |--------------------------------------------------------------------------
    */

    'thresholds' => [
        'temperature' => [
            'cold_max' => 18.0,
            'comfortable_max' => 28.0,
            'warm_max' => 32.0,
        ],
        'humidity' => [
            'dry_max' => 30.0,
            'optimal_max' => 65.0,
            'humid_max' => 75.0,
        ],
        'gas_index' => [
            'good_max' => 150,
            'moderate_max' => 250,
            'poor_max' => 400,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Support Links (FR-5)
    |--------------------------------------------------------------------------
    */

    'support' => [
        'docs_url' => env('AEROMONITOR_DOCS_URL', 'https://github.com/aeromonitor/docs'),
        'email' => env('AEROMONITOR_SUPPORT_EMAIL', 'support@aeromonitor.local'),
    ],

];
