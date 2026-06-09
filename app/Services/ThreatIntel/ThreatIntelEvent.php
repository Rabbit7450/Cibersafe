<?php

namespace App\Services\ThreatIntel;

final class ThreatIntelEvent
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $externalId,
        public readonly string $sourceName,
        public readonly string $sourceType,
        public readonly string $threatType,
        public readonly ?string $url,
        public readonly ?string $ip,
        public readonly ?string $countryCode,
        public readonly string $description,
        public readonly float $confidence,
        public readonly array $raw = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'source_name' => $this->sourceName,
            'source_type' => $this->sourceType,
            'threat_type' => $this->threatType,
            'url' => $this->url,
            'ip' => $this->ip,
            'country_code' => $this->countryCode,
            'description' => $this->description,
            'confidence' => $this->confidence,
            'raw' => $this->raw,
        ];
    }
}
