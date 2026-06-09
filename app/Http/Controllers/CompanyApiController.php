<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Attack;
use App\Models\Prediction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyApiController extends Controller
{
    public function ping(Request $request): JsonResponse
    {
        $company = $request->attributes->get('company');
        $apiKey = $request->attributes->get('company_api_key');

        return response()->json([
            'status' => 'ok',
            'company' => [
                'id' => $company?->id,
                'name' => $company?->name,
            ],
            'api_key' => [
                'id' => $apiKey?->id,
                'name' => $apiKey?->name,
                'last_used_at' => optional($apiKey?->last_used_at)?->toDateTimeString(),
            ],
            'server_time' => now()->toDateTimeString(),
        ]);
    }

    public function intelSummary(Request $request): JsonResponse
    {
        $company = $request->attributes->get('company');
        if (! $company) {
            return response()->json(['error' => 'company_context_missing'], 401);
        }

        $from = now()->subHours(24);

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
            ],
            'window' => [
                'from' => $from->toDateTimeString(),
                'to' => now()->toDateTimeString(),
            ],
            'metrics' => [
                'attacks_total' => Attack::where('company_id', $company->id)->count(),
                'attacks_24h' => Attack::where('company_id', $company->id)
                    ->where('fecha_detectada', '>=', $from)
                    ->count(),
                'predictions_24h' => Prediction::where('company_id', $company->id)
                    ->where('fecha', '>=', $from)
                    ->count(),
                'alerts_open' => Alert::where('company_id', $company->id)
                    ->whereIn('estado', ['nueva', 'pendiente', 'investigando'])
                    ->count(),
            ],
        ]);
    }
}
