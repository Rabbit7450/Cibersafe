<?php

namespace App\Services\ThreatIntel;

class BoliviaFilterService
{
    /**
     * @param array<string, mixed> $geo
     */
    public function isBoliviaRelated(ThreatIntelEvent $event, array $geo = []): bool
    {
        // Permite desactivar el filtro por país para que la ingesta OSINT sea utilizable
        // en entornos donde la mayoría de feeds no trae geolocalización BO explícita.
        if (! (bool) config('services.threatintel.bolivia_only', true)) {
            return true;
        }

        $countryFromEvent = strtoupper((string) ($event->countryCode ?? ''));
        $countryFromGeo = strtoupper((string) ($geo['country_code'] ?? ''));
        $countryNameGeo = strtolower((string) ($geo['country'] ?? ''));
        if (in_array('BO', [$countryFromEvent, $countryFromGeo], true)) {
            return true;
        }
        if ($countryNameGeo !== '' && str_contains($countryNameGeo, 'bolivia')) {
            return true;
        }

        $urlHost = null;
        if ($event->url !== null) {
            $urlHost = strtolower((string) parse_url($event->url, PHP_URL_HOST));
        }

        $haystack = strtolower(
            $event->description . ' ' .
            json_encode($event->raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ' ' .
            ($event->url ?? '')
        );

        return str_contains($haystack, 'bolivia')
            || str_contains($haystack, 'boliv')
            || str_contains($haystack, 'la paz')
            || str_contains($haystack, 'santa cruz')
            || str_contains($haystack, 'cochabamba')
            || str_contains($haystack, 'sucre')
            || str_contains($haystack, 'oruro')
            || str_contains($haystack, 'potos')
            || str_contains($haystack, 'tarija')
            || str_contains($haystack, 'beni')
            || str_contains($haystack, 'pando')
            || ($urlHost !== null && str_ends_with($urlHost, '.bo'))
            || str_contains($haystack, '"bo"')
            || str_contains($haystack, 'country_code":"bo')
            || str_contains($haystack, '"country_code":"bo"');
    }
}
