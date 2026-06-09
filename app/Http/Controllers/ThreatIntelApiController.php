<?php

namespace App\Http\Controllers;

use App\Models\Attack;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ThreatIntelApiController extends Controller
{
    public function recentBolivia(Request $request): JsonResponse
    {
        $limit = max(1, min(100, (int) $request->integer('limit', 25)));

        $items = Attack::query()
            ->whereHas('source', fn ($query) => $query->where('tipo', 'osint'))
            ->orderByDesc('fecha_detectada')
            ->limit($limit)
            ->get([
                'id_ataques',
                'tipo_ataque',
                'nivel_riesgo',
                'risk_score',
                'clasificacion_predicha',
                'confianza',
                'id_ip',
                'id_fuente',
                'fecha_detectada',
            ]);

        return response()->json([
            'count' => $items->count(),
            'items' => $items,
        ]);
    }
}
