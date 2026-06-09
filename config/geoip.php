<?php

return [
    /**
     * Path to MaxMind GeoIP2 ASN database file.
     * Set MAXMIND_ASN_DB in your .env to override.
     */
    'asn_db_path' => env('MAXMIND_ASN_DB', storage_path('GeoIP/GeoLite2-ASN.mmdb')),
];
