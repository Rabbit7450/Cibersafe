<?php

namespace App\Http\Controllers;

use App\Models\Attack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttackHistoricsController extends Controller
{
    /**
     * Estadísticas históricas de ataques para el panel lateral del SOC.
     */
    public function stats(Request $request): JsonResponse
    {
        $now = now();
        $oneDay = $now->clone()->subDay();
        $oneWeek = $now->clone()->subWeek();
        $oneMonth = $now->clone()->subMonth();

        $base = Attack::query()->excludingDemo()->boliviaFocused();

        $attacksLastDay = (clone $base)->where('fecha_detectada', '>=', $oneDay)->count();
        $attacksLastWeek = (clone $base)->where('fecha_detectada', '>=', $oneWeek)->count();
        $attacksLastMonth = (clone $base)->where('fecha_detectada', '>=', $oneMonth)->count();
        $attacksTotal = (clone $base)->count();

        $topAttackTypes = (clone $base)
            ->where('fecha_detectada', '>=', $oneMonth)
            ->select('tipo_ataque')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('tipo_ataque')
            ->orderByDesc('count')
            ->limit(5)
            ->get();

        $topCountries = (clone $base)
            ->join('ips', 'ataques.id_ip', '=', 'ips.id_ip')
            ->where('fecha_detectada', '>=', $oneMonth)
            ->whereNotNull('ips.pais')
            ->select('ips.pais', DB::raw('COUNT(*) as count'))
            ->groupBy('ips.pais')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['pais' => $row->pais ?? 'Desconocido', 'count' => (int) $row->count]);

        $riskDistribution = (clone $base)
            ->where('fecha_detectada', '>=', $oneMonth)
            ->select('nivel_riesgo')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('nivel_riesgo')
            ->get()
            ->keyBy('nivel_riesgo');

        $lastAttack = (clone $base)
            ->with('ip')
            ->orderByDesc('fecha_detectada')
            ->first();

        return response()->json([
            'stats_by_period' => [
                'last_day' => $attacksLastDay,
                'last_week' => $attacksLastWeek,
                'last_month' => $attacksLastMonth,
                'total' => $attacksTotal,
            ],
            'top_attack_types' => $topAttackTypes->map(fn ($a) => [
                'tipo' => $a->tipo_ataque,
                'count' => $a->count,
            ]),
            'top_countries' => $topCountries,
            'risk_distribution' => [
                'alto' => $riskDistribution->get('alto')?->count ?? 0,
                'medio' => $riskDistribution->get('medio')?->count ?? 0,
                'bajo' => $riskDistribution->get('bajo')?->count ?? 0,
            ],
            'last_attack' => $lastAttack ? [
                'tipo' => $lastAttack->tipo_ataque,
                'riesgo' => $lastAttack->nivel_riesgo,
                'ip' => $lastAttack->ip?->direccion_ip,
                'pais' => $lastAttack->ip?->pais,
                'fecha' => $lastAttack->fecha_detectada?->toIso8601String(),
            ] : null,
            'generated_at' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
