<?php

namespace App\Http\Controllers;

use App\Models\Attack;
use App\Models\IntelligenceSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttackMapGeoJsonController extends Controller
{
    /**
     * GeoJSON de ataques con coordenadas (IPs geolocalizadas).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $limit = min(max((int) $request->query('limit', 500), 1), 2000);
        $riesgo = trim(mb_strtolower((string) $request->query('riesgo', '')));
        $desde = $request->query('desde');
        $hasta = $request->query('hasta');

        $attacksQuery = Attack::query()
            ->excludingDemo()
            ->boliviaFocused()
            ->with(['ip:id_ip,direccion_ip,pais,latitud,longitud'])
            ->geolocated();

        if ($riesgo !== '') {
            $attacksQuery->whereRaw("LOWER(COALESCE(nivel_riesgo, '')) LIKE ?", ["%{$riesgo}%"]);
        }

        if (is_string($desde) && $desde !== '') {
            try {
                $attacksQuery->where('fecha_detectada', '>=', Carbon::parse($desde));
            } catch (\Throwable) {
                // Ignora filtros de fecha inválidos.
            }
        }

        if (is_string($hasta) && $hasta !== '') {
            try {
                $attacksQuery->where('fecha_detectada', '<=', Carbon::parse($hasta));
            } catch (\Throwable) {
                // Ignora filtros de fecha inválidos.
            }
        }

        $attacks = $attacksQuery
            ->orderByDesc('fecha_detectada')
            ->limit($limit)
            ->get();

        $lastAttackDate = $attacks->max('fecha_detectada');
        $lastSourceSyncDate = IntelligenceSource::query()->max('actualizado_en');

        $features = $attacks->map(function (Attack $attack) {
            $coords = $this->coordinatesFor($attack);
            if ($coords === null) {
                return null;
            }

            $ip = $attack->ip;
            [$lng, $lat] = $coords;

            return [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [$lng, $lat],
                ],
                'properties' => [
                    'id' => $attack->id_ataques,
                    'tipo' => $attack->tipo_ataque,
                    'riesgo' => $attack->nivel_riesgo,
                    'probabilidad_nn' => $attack->probabilidad_nn,
                    'confianza' => $attack->confianza,
                    'clasificacion_predicha' => $attack->clasificacion_predicha,
                    'fecha' => $attack->fecha_detectada?->toIso8601String(),
                    'ip' => $ip?->direccion_ip,
                    'pais' => $ip?->pais,
                    'url' => is_array($attack->datos_json) ? ($attack->datos_json['url'] ?? null) : null,
                ],
            ];
        })->filter()->values();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => [
                'total' => $features->count(),
                'riesgo' => $riesgo !== '' ? $riesgo : null,
                'generated_at' => now()->toIso8601String(),
                'last_attack_at' => $lastAttackDate?->toIso8601String(),
                'last_source_sync_at' => $lastSourceSyncDate ? Carbon::parse($lastSourceSyncDate)->toIso8601String() : null,
            ],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * @return array{0: float, 1: float}|null [lng, lat]
     */
    private function coordinatesFor(Attack $attack): ?array
    {
        $ip = $attack->ip;
        if ($ip !== null && $ip->latitud !== null && $ip->longitud !== null) {
            return [(float) $ip->longitud, (float) $ip->latitud];
        }

        $datos = is_array($attack->datos_json) ? $attack->datos_json : [];
        $geo = is_array($datos['geo'] ?? null) ? $datos['geo'] : [];
        if (isset($geo['lon'], $geo['lat']) && is_numeric($geo['lon']) && is_numeric($geo['lat'])) {
            return [(float) $geo['lon'], (float) $geo['lat']];
        }

        return null;
    }
}
