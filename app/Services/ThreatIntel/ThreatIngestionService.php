<?php

namespace App\Services\ThreatIntel;

use App\Models\Alert;
use App\Models\Attack;
use App\Models\IntelligenceSource;
use App\Models\IpAddress;
use App\Models\Prediction;
use App\Services\NeuralThreatScoringService;
use App\Services\ThreatIntel\Contracts\ThreatFeedClient;
use Illuminate\Support\Str;

class ThreatIngestionService
{
    /**
     * @param array<ThreatFeedClient> $clients
     * @return array{processed:int,inserted:int,alerts:int,skipped:int}
     */
    public function ingest(array $clients, int $limitPerClient = 150, ?int $companyId = null): array
    {
        $stats = ['processed' => 0, 'inserted' => 0, 'alerts' => 0, 'skipped' => 0];

        foreach ($clients as $client) {
            $source = IntelligenceSource::firstOrCreate(
                ['nombre' => $client->sourceName()],
                [
                    'tipo' => $client->sourceType(),
                    'url' => null,
                    'descripcion' => 'Fuente OSINT integrada por pipeline automático.',
                    'confiabilidad' => 'media',
                    'actualizado_en' => now(),
                ]
            );

            foreach ($client->fetchEvents($limitPerClient) as $event) {
                $stats['processed']++;
                $eventHash = $this->makeEventHash($event);
                if (Attack::query()->where('event_hash', $eventHash)->exists()) {
                    $stats['skipped']++;
                    continue;
                }

                $ip = $this->resolveIp($event);
                $geo = ['country_code' => null, 'country' => null, 'lat' => null, 'lon' => null];

                if ($ip !== null) {
                    $geo = app(GeoIpService::class)->lookup($ip);
                }

                if (! app(BoliviaFilterService::class)->isBoliviaRelated($event, $geo)) {
                    $stats['skipped']++;
                    continue;
                }

                $ipRecord = $this->upsertIp($ip, $geo);
                $features = $this->toFeatures($event, $geo);
                $score = app(NeuralThreatScoringService::class)->score($features);
                $riskScore = (int) ($score['risk_score'] ?? 0);
                $riskLevel = (string) ($score['risk_level'] ?? 'medio');
                $nnMeta = [
                    'model_loaded' => (bool) ($score['model_loaded'] ?? false),
                    'fallback_used' => (bool) ($score['fallback_used'] ?? false),
                    'fallback_reason' => $score['fallback_reason'] ?? null,
                ];

                $attack = Attack::create([
                    'external_event_id' => $event->externalId,
                    'event_hash' => $eventHash,
                    'tipo_ataque' => $this->mapThreatType($event->threatType),
                    'descripcion' => $event->description,
                    'fecha_detectada' => now(),
                    'nivel_riesgo' => $riskLevel,
                    'risk_score' => $riskScore,
                    'clasificacion_predicha' => (string) ($score['threat_class'] ?? null),
                    'confianza' => (float) ($score['high_risk_probability'] ?? $event->confidence),
                    'id_ip' => $ipRecord?->id_ip,
                    'id_fuente' => $source->id_fuente,
                    'company_id' => $companyId,
                    'probabilidad_nn' => (float) ($score['high_risk_probability'] ?? 0.0),
                    'datos_json' => array_merge($event->toArray(), ['geo' => $geo, 'nn' => $nnMeta]),
                ]);

                Prediction::create([
                    'id_ataque' => $attack->id_ataques,
                    'company_id' => $companyId,
                    'probabilidad' => (float) ($score['high_risk_probability'] ?? 0.0),
                    'etiqueta_predicha' => (string) ($score['threat_class'] ?? 'desconocido'),
                    'confianza' => (float) ($score['high_risk_probability'] ?? 0.0),
                    'risk_score' => $riskScore,
                    'datos_entrada' => $features,
                    'tipo_prediccion' => 'threat_classification_and_risk',
                    'source_pipeline' => 'osint_bolivia_v1',
                    'fecha' => now(),
                ]);

                if ($riskScore >= (int) config('services.threatintel.alert_threshold', 70)) {
                    Alert::create([
                        'id_ataque' => $attack->id_ataques,
                        'company_id' => $companyId,
                        'mensaje' => 'IOC OSINT Bolivia con riesgo alto detectado por pipeline automático.',
                        'prioridad' => $riskScore >= 85 ? 'Critica' : 'Alta',
                        'estado' => 'Pendiente',
                        'fecha' => now(),
                        'contexto' => ['risk_score' => $riskScore, 'source' => $client->sourceName()],
                    ]);
                    $stats['alerts']++;
                }

                $source->actualizado_en = now();
                $source->save();
                $stats['inserted']++;
            }
        }

        return $stats;
    }

    private function resolveIp(ThreatIntelEvent $event): ?string
    {
        if ($event->ip !== null && filter_var($event->ip, FILTER_VALIDATE_IP)) {
            return $event->ip;
        }

        return app(HostResolverService::class)->resolveFromUrl($event->url);
    }

    /**
     * @param array<string, mixed> $geo
     */
    private function upsertIp(?string $ip, array $geo): ?IpAddress
    {
        if ($ip === null) {
            return null;
        }

        $record = IpAddress::firstOrCreate(
            ['direccion_ip' => $ip],
            [
                'pais' => $geo['country'] ?? null,
                'latitud' => $geo['lat'] ?? null,
                'longitud' => $geo['lon'] ?? null,
                'es_maliciosa' => true,
                'primera_detectada' => now(),
                'metadata' => ['country_code' => $geo['country_code'] ?? null],
            ]
        );

        $updates = [];
        if ($record->latitud === null && $geo['lat'] !== null) {
            $updates['latitud'] = $geo['lat'];
        }
        if ($record->longitud === null && $geo['lon'] !== null) {
            $updates['longitud'] = $geo['lon'];
        }
        if (($record->pais === null || $record->pais === '') && ! empty($geo['country'])) {
            $updates['pais'] = $geo['country'];
        }
        if (! $record->es_maliciosa) {
            $updates['es_maliciosa'] = true;
        }

        if ($updates !== []) {
            $record->fill($updates);
            $record->save();
        }

        return $record;
    }

    /**
     * @param array<string, mixed> $geo
     * @return array<string, float>
     */
    private function toFeatures(ThreatIntelEvent $event, array $geo): array
    {
        $url = (string) ($event->url ?? '');
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        $path = parse_url($url, PHP_URL_PATH) ?: '';

        $entropy = min(1.0, (float) (strlen(count_chars($host, 3)) / 20));
        $pathDepth = min(1.0, (float) substr_count((string) $path, '/') / 10);
        $suspiciousTld = Str::endsWith($host, ['.ru', '.top', '.xyz', '.zip']) ? 0.9 : 0.2;
        $reputationHits = min(1.0, (float) ($event->confidence + ($event->threatType === 'phishing' ? 0.1 : 0.0)));
        $dnsAge = (($geo['country_code'] ?? null) === 'BO') ? 0.3 : 0.6;

        return [
            'entropy_norm' => max(0.0, min(1.0, $entropy)),
            'dns_age_days_norm' => max(0.0, min(1.0, $dnsAge)),
            'path_depth_norm' => max(0.0, min(1.0, $pathDepth)),
            'suspicious_tld_score' => max(0.0, min(1.0, $suspiciousTld)),
            'reputation_list_hits_norm' => max(0.0, min(1.0, $reputationHits)),
        ];
    }

    private function makeEventHash(ThreatIntelEvent $event): string
    {
        $stablePayload = implode('|', [
            $event->sourceName,
            $event->externalId,
            (string) $event->url,
            (string) $event->ip,
            $event->threatType,
        ]);

        return hash('sha256', $stablePayload);
    }

    private function mapThreatType(string $rawThreat): string
    {
        $raw = strtolower($rawThreat);
        if (str_contains($raw, 'phish')) {
            return 'phishing';
        }
        if (str_contains($raw, 'malware')) {
            return 'malware';
        }
        if (str_contains($raw, 'scan')) {
            return 'scan';
        }
        if (str_contains($raw, 'brute')) {
            return 'brute_force';
        }

        return 'suspicious_activity';
    }
}
