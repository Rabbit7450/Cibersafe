<?php

return [
    'rotation' => [
        'max_age_days' => (int) env('COMPANY_API_ROTATION_MAX_AGE_DAYS', 90),
    ],

    'quotas' => [
        'store' => env('COMPANY_API_QUOTA_STORE', 'redis'),
        'daily_per_key' => (int) env('COMPANY_API_DAILY_PER_KEY', 50000),
        'monthly_per_key' => (int) env('COMPANY_API_MONTHLY_PER_KEY', 1200000),
        'daily_per_company' => (int) env('COMPANY_API_DAILY_PER_COMPANY', 150000),
        'monthly_per_company' => (int) env('COMPANY_API_MONTHLY_PER_COMPANY', 3600000),
        'daily_ingest_per_key' => (int) env('COMPANY_API_DAILY_INGEST_PER_KEY', 20000),
        'monthly_ingest_per_key' => (int) env('COMPANY_API_MONTHLY_INGEST_PER_KEY', 600000),
        'daily_ingest_per_company' => (int) env('COMPANY_API_DAILY_INGEST_PER_COMPANY', 60000),
        'monthly_ingest_per_company' => (int) env('COMPANY_API_MONTHLY_INGEST_PER_COMPANY', 1800000),
    ],

    'ingest' => [
        'max_payload_bytes' => (int) env('COMPANY_API_MAX_PAYLOAD_BYTES', 65536),
        'timestamp_tolerance_seconds' => (int) env('COMPANY_API_TIMESTAMP_TOLERANCE_SECONDS', 300),
        'nonce_ttl_seconds' => (int) env('COMPANY_API_NONCE_TTL_SECONDS', 600),
        'nonce_store' => env('COMPANY_API_NONCE_STORE', 'redis'),
        'require_hmac_signature' => (bool) env('COMPANY_API_REQUIRE_HMAC_SIGNATURE', true),
        'required_payload_keys' => ['source', 'raw', 'meta'],
    ],
];
