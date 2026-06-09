<?php

namespace App\Services\ThreatIntel;

use App\Models\Attack;
use App\Models\IpAddress;
use Illuminate\Support\Facades\Cache;

class AttackGeolocationService
{
    public function __construct(
        private readonly HostResolverService $hostResolver,
        private readonly GeoIpService $geoIp,
    ) {}

    /**
     * @return array{processed:int,linked:int,geolocated:int,skipped:int}
     */
    public function enrichRecent(int $limit = 200): array
    {
        $stats = ['processed' => 0, 'linked' => 0, 'geolocated' => 0, 'skipped' => 0];

        $attacks = Attack::query()
            ->with('ip')
            ->where(function ($query) {
                $query->whereNull('id_ip')
                    ->orWhereHas('ip', function ($ipQuery) {
                        $ipQuery->whereNull('latitud')->orWhereNull('longitud');
                    });
            })
            ->orderByDesc('fecha_detectada')
            ->limit($limit)
            ->get();

        foreach ($attacks as $attack) {
            $stats['processed']++;
            $hadIp = $attack->id_ip !== null;

            if ($this->enrichAttack($attack)) {
                $stats['geolocated']++;
                $attack->refresh();
                if (! $hadIp && $attack->id_ip !== null) {
                    $stats['linked']++;
                }
            } else {
                $stats['skipped']++;
            }
        }

        if ($stats['geolocated'] > 0) {
            $this->clearMapCaches();
        }

        return $stats;
    }

    public function enrichAttack(Attack $attack): bool
    {
        $ip = $attack->ip?->direccion_ip;
        $datos = is_array($attack->datos_json) ? $attack->datos_json : [];
        $url = (string) ($datos['url'] ?? '');

        if ($ip === null || $ip === '') {
            if (! empty($datos['ip']) && filter_var((string) $datos['ip'], FILTER_VALIDATE_IP)) {
                $ip = (string) $datos['ip'];
            } else {
                $ip = $this->hostResolver->resolveFromUrl($url);
            }
        }

        if ($ip === null) {
            return false;
        }

        $geo = $this->geoIp->lookup($ip);
        if ($geo['lat'] === null || $geo['lon'] === null) {
            return false;
        }

        $ipRecord = $this->upsertIp($ip, $geo);

        $mergedDatos = array_merge($datos, ['geo' => $geo, 'resolved_ip' => $ip]);
        $dirty = false;

        if ($attack->id_ip !== $ipRecord->id_ip) {
            $attack->id_ip = $ipRecord->id_ip;
            $dirty = true;
        }

        if ($attack->datos_json !== $mergedDatos) {
            $attack->datos_json = $mergedDatos;
            $dirty = true;
        }

        if ($dirty) {
            $attack->save();
        }

        return true;
    }

    /**
     * @param array{country_code:?string,country:?string,lat:?float,lon:?float} $geo
     */
    private function upsertIp(string $ip, array $geo): IpAddress
    {
        $record = IpAddress::firstOrCreate(
            ['direccion_ip' => $ip],
            [
                'pais' => $geo['country'] ?? null,
                'latitud' => $geo['lat'],
                'longitud' => $geo['lon'],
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

    public function clearMapCaches(): void
    {
        Cache::forget('soc.summary.v1');
    }
}
