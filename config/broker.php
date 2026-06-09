<?php

return [
    // Broker type: 'redis' or 'kafka' (kafka not implemented in MVP)
    'driver' => env('BROKER_DRIVER', 'redis'),

    'redis' => [
        'connection' => env('BROKER_REDIS_CONNECTION', 'default'),
        'channel' => env('BROKER_REDIS_CHANNEL', 'ciber:events'),
        // Stream settings
        'use_streams' => env('BROKER_USE_STREAMS', true),
        'stream' => env('BROKER_REDIS_STREAM', 'ciber:events:stream'),
        'group' => env('BROKER_REDIS_GROUP', 'ciber_group'),
    ],

    'kafka' => [
        'brokers' => env('KAFKA_BROKERS', 'localhost:9092'),
        'topic' => env('KAFKA_TOPIC', 'ciber-events'),
    ],
];
