<?php

return [
    'driver' => env('STORAGE_DRIVER', 'elastic'),

    'elastic' => [
        'host' => env('ELASTIC_HOST', 'http://localhost:9200'),
        'index' => env('ELASTIC_INDEX', 'ciber-events'),
        'user' => env('ELASTIC_USER', null),
        'pass' => env('ELASTIC_PASS', null),
        'timeout' => env('ELASTIC_TIMEOUT', 10),
    ],
];
