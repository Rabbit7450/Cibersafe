<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'threatintel' => [
        'openphish_url' => env('THREATINTEL_OPENPHISH_URL', 'https://openphish.com/feed.txt'),
        'urlhaus_csv' => env('THREATINTEL_URLHAUS_CSV', 'https://urlhaus.abuse.ch/downloads/csv_recent/'),
        'geoip_url' => env('THREATINTEL_GEOIP_URL', 'http://ip-api.com/json'),
        'alert_threshold' => (int) env('THREATINTEL_ALERT_THRESHOLD', 70),
        'ingest_every_minutes' => max(5, (int) env('THREATINTEL_INGEST_EVERY_MINUTES', 15)),
        'map_refresh_seconds' => max(15, (int) env('SOC_MAP_REFRESH_SECONDS', 30)),
        // true = solo eventos OSINT relacionados con Bolivia (BO, .bo, geolocalización, etc.).
        'bolivia_only' => (bool) env('THREATINTEL_BOLIVIA_ONLY', true),
        'ingest_limit_per_client' => max(10, (int) env('THREATINTEL_INGEST_LIMIT', 120)),
        // Con filtro Bolivia se escanean más IOCs por ciclo para encontrar coincidencias reales.
        'ingest_limit_per_client_bolivia' => max(50, (int) env('THREATINTEL_INGEST_LIMIT_BOLIVIA', 400)),
        'bolivia_scan_max_lines' => max(1000, (int) env('THREATINTEL_BOLIVIA_SCAN_MAX_LINES', 20000)),
        'bolivia_geo_lookup_budget' => max(10, (int) env('THREATINTEL_BOLIVIA_GEO_LOOKUP_BUDGET', 80)),
        'ml_python_bin' => env('THREATINTEL_ML_PYTHON_BIN', 'python'),
        'ml_predict_timeout_seconds' => max(5, (int) env('THREATINTEL_ML_PREDICT_TIMEOUT_SECONDS', 20)),
        'ml_train_timeout_seconds' => max(60, (int) env('THREATINTEL_ML_TRAIN_TIMEOUT_SECONDS', 1800)),
        'ml_retrain_hour_utc' => max(0, min(23, (int) env('THREATINTEL_ML_RETRAIN_HOUR_UTC', 3))),
        'ml_bootstrap_on_start' => (bool) env('THREATINTEL_ML_BOOTSTRAP_ON_START', true),
        'ml_bootstrap_if_missing' => (bool) env('THREATINTEL_ML_BOOTSTRAP_IF_MISSING', true),
        'ml_bootstrap_run_ingest' => (bool) env('THREATINTEL_ML_BOOTSTRAP_RUN_INGEST', true),
        'ml_bootstrap_epochs' => max(5, (int) env('THREATINTEL_ML_BOOTSTRAP_EPOCHS', 20)),
    ],

];
