<?php
namespace App\Http\Controllers;
use App\Models\Attack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class datos_historicos extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        $now = now();
        $oneDay = $now->clone()->subDay();
        $oneWeek = $now->clone()->subWeek();
        $oneMonth = $now->clone()->subMonth();

        $attacksLastDay = Attack::where('fecha_detectada', '>=', $oneDay)->count();
        $attacksLastWeek = Attack::where('fecha_detectada', '>=', $oneWeek)->count();
        $attacksLastMonth = Attack::where('fecha_detectada', '>=', $oneMonth)->count();
        $attacksTotal = Attack::count();

        $topAttacks = Attack::where('fecha_detectada', '>=', $oneMonth)
            ->select('tipo_ataque')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('tipo_ataque')
            ->orderByDesc('count')
            ->limit(5)
            ->get();

        $riskDistribution = Attack::where('fecha_detectada', '>=', $oneMonth)
            ->select('nivel_riesgo')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('nivel_riesgo')
            ->keyBy('nivel_riesgo')
            ->get();
        
        $lastAttack = Attack::with('ip')->orderByDesc('fecha_detectada')->first();  

        return response()->json([
            'stats_by_period' => [
                'last_day' => $attacksLastDay,
                'last_week' => $attacksLastWeek,
                'last_month' => $attacksLastMonth,
                'total' => $attacksTotal,
            ],
            'top_attacks_types' => $topAttacks->map(fn($a) => ['tipo_ataque' => $a->tipo_ataque, 'count' => $a->count]),
            //'risk_distribution' => $riskDistribution->mapWithKeys(fn($r) => [$r->nivel_riesgo ?? 'Desconocido' => $r->count]),
            'last_attack' => $lastAttack ? [
                'id' => $lastAttack->id_ataque,
                'tipo_ataque' => $lastAttack->tipo_ataque,
                'nivel_riesgo' => $lastAttack->nivel_riesgo,
                'fecha_detectada' => Carbon::parse($lastAttack->fecha_detectada)->toDateTimeString(),
                'ip' => $lastAttack->ip ? [
                    'direccion_ip' => $lastAttack->ip->direccion_ip,
                    'pais' => $lastAttack->ip->pais,
                ] : null,
            ] : null,
        ]);
    }
}