<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Attack;
use App\Models\IntelligenceSource;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

class SocController extends Controller
{
    public function index(): View
    {
        $geoBase = Attack::query()->excludingDemo()->boliviaFocused()->geolocated();
        $lastAlertAt = Alert::max('fecha');
        $lastAttackAt = (clone $geoBase)->max('fecha_detectada');
        $sourceSyncAt = IntelligenceSource::query()->max('actualizado_en');

        return view('sections.soc', [
            'geolocatedAttacks' => (clone $geoBase)->count(),
            'highRiskAttacks' => (clone $geoBase)
                ->where(function ($query) {
                    $query->whereRaw("LOWER(COALESCE(nivel_riesgo, '')) LIKE ?", ['%alto%'])
                        ->orWhereRaw("LOWER(COALESCE(nivel_riesgo, '')) LIKE ?", ['%crit%']);
                })
                ->count(),
            'mediumRiskAttacks' => (clone $geoBase)
                ->whereRaw("LOWER(COALESCE(nivel_riesgo, '')) LIKE ?", ['%medio%'])
                ->count(),
            'lastAttackAt' => $lastAttackAt ? Carbon::parse($lastAttackAt) : null,
            'lastAlertAt' => $lastAlertAt ? Carbon::parse($lastAlertAt) : null,
            'alertsLast24h' => Alert::query()->where('fecha', '>=', now()->subDay())->count(),
            'topCountries' => Attack::query()
                ->excludingDemo()
                ->boliviaFocused()
                ->join('ips', 'ataques.id_ip', '=', 'ips.id_ip')
                ->whereNotNull('ips.latitud')
                ->whereNotNull('ips.longitud')
                ->select('ips.pais', DB::raw('COUNT(*) as total'))
                ->groupBy('ips.pais')
                ->orderByDesc('total')
                ->limit(5)
                ->get(),
            'recentGeoEvents' => Attack::query()
                ->excludingDemo()
                ->boliviaFocused()
                ->with('ip')
                ->geolocated()
                ->orderByDesc('fecha_detectada')
                ->limit(8)
                ->get(),
            'sourceSyncAt' => $sourceSyncAt ? Carbon::parse($sourceSyncAt) : null,
            'sourceCount' => IntelligenceSource::count(),
        ]);
    }
}
