<?php

return [
    // GeoIP provider: 'maxmind' to use geoip2 if installed, or 'ipinfo' to use external API
    'geoip_provider' => env('ENR_GEOIP_PROVIDER', 'ipinfo'),
    'ipinfo' => [
        'token' => env('IPINFO_TOKEN', ''),
        'endpoint' => env('IPINFO_ENDPOINT', 'https://ipinfo.io'),
    ],

    // Threat intel feeds (simple list of HTTP JSON feeds of IOCs)
    'threat_feeds' => explode(',', env('ENR_THREAT_FEEDS', '')),

    // Local allowlist/denylist (simple, comma separated)
    'allowlist' => explode(',', env('ENR_ALLOWLIST', '')),
    'denylist' => explode(',', env('ENR_DENYLIST', '')),
];
