<?php

return [
    'slack' => [
        'enabled' => env('NOTIFICATIONS_SLACK_ENABLED', false),
        'webhook' => env('NOTIFICATIONS_SLACK_WEBHOOK', ''),
    ],
];
