<?php

namespace App\Services\GeoIp;

use GeoIp2\Database\Reader;
use Illuminate\Support\Facades\Log;

final class AsnResolver
{
    public function __construct(private readonly string $dbPath)
    {
    }

    /**
     * @return string|null ASN like "AS64512" or null if unknown
     */
    public function resolve(string $ip): ?string
    {
        if (! file_exists($this->dbPath)) {
            return null;
        }

        try {
            $reader = new Reader($this->dbPath);
            $record = $reader->asn($ip);
            $asn = $record->autonomousSystemNumber;
            return $asn ? (string) $asn : null;
        } catch (\Throwable $e) {
            Log::warning('ASN lookup failed: ' . $e->getMessage());
            return null;
        }
    }
}
