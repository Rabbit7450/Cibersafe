<?php

return [
    // Shared secret for simple collector authentication. Prefer mTLS or per-agent tokens in production.
    'shared_secret' => env('COLLECTOR_SHARED_SECRET', null),

    // Allowed IPs (CIDR) for collectors. Empty = allow all (not recommended).
    'allowed_ips' => env('COLLECTOR_ALLOWED_IPS', ''),

    // Receiver settings
    'receivers' => [
        'http' => [
            'enabled' => true,
            'path' => '/collectors/ingest',
        ],
    ],
];
