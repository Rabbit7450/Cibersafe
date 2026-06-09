<?php

namespace App\Services\ThreatIntel\Contracts;

interface ThreatFeedClient
{
    public function sourceName(): string;

    public function sourceType(): string;

    /**
     * @return array<\App\Services\ThreatIntel\ThreatIntelEvent>
     */
    public function fetchEvents(int $limit = 200): array;
}
