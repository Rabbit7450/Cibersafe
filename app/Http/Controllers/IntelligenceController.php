<?php

namespace App\Http\Controllers;

use App\Models\Attack;
use App\Models\Prediction;
use App\Models\IntelligenceSource;
use App\Models\Alert;
use App\Models\IpAddress;
use App\Services\NeuralThreatScoringService;
use App\Services\ThreatIntel\Clients\OpenPhishClient;
use App\Services\ThreatIntel\Clients\UrlhausClient;
use App\Services\ThreatIntel\ThreatIngestionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;
use App\Models\Company;

class IntelligenceController extends Controller
{
    public function index(): View
    {
        $summary = Cache::remember('intel.summary.v1', 60, fn () => $this->buildSummary());

        return view('sections.intel', $summary);
    }

    private function buildSummary(): array
    {
        $osintAttacksQuery = Attack::query()->whereHas('source', fn ($query) => $query->where('tipo', 'osint'));
        $latestOsintAt = (clone $osintAttacksQuery)->max('fecha_detectada');

        return [
            'recentBoliviaOsint' => (clone $osintAttacksQuery)
                ->with('source')
                ->orderByDesc('fecha_detectada')
                ->limit(10)
                ->get(),
            'osintSourcesCount' => IntelligenceSource::query()->where('tipo', 'osint')->count(),
            'osintEventsCount' => (clone $osintAttacksQuery)->count(),
            'highRiskOsintCount' => (clone $osintAttacksQuery)
                ->where(function ($query) {
                    $query->whereRaw("LOWER(COALESCE(nivel_riesgo, '')) LIKE ?", ['%alto%'])
                        ->orWhereRaw("LOWER(COALESCE(nivel_riesgo, '')) LIKE ?", ['%crit%']);
                })
                ->count(),
            'latestOsintAt' => $latestOsintAt ? Carbon::parse($latestOsintAt) : null,
            'topSources' => IntelligenceSource::query()
                ->where('tipo', 'osint')
                ->withCount('attacks')
                ->orderByDesc('attacks_count')
                ->limit(5)
                ->get(),
            'topIps' => IpAddress::query()
                ->select('ips.direccion_ip', DB::raw('COUNT(ataques.id_ataques) as total'))
                ->join('ataques', 'ips.id_ip', '=', 'ataques.id_ip')
                ->groupBy('ips.direccion_ip')
                ->orderByDesc('total')
                ->limit(8)
                ->get(),
            'recentAlerts' => Alert::query()
                ->with(['attack.source'])
                ->orderByDesc('fecha')
                ->limit(5)
                ->get(),
            'companies' => Company::orderBy('name')->get(),
        ];
    }

    public function pdf(Request $request)
    {
        $summary = Cache::remember('intel.summary.v1', 60, fn () => $this->buildSummary());

        // Security notification for export
        try {
            app(\App\Support\SecurityAlertService::class)->notify(
                $request,
                'intel.pdf.downloaded',
                'medium',
                'Reporte de Inteligencia descargado',
                'Se descargó el reporte de Inteligencia',
                route('intel'),
                ['admin'],
                null,
                ['scope' => 'intel']
            );
        } catch (\Throwable $e) {
            report($e);
        }

        $pdf = Pdf::loadView('sections.intel_pdf', is_array($summary) ? $summary : [])->setPaper('a4', 'portrait');

        $filename = 'intel_report_' . now()->format('Ymd_His') . '.pdf';

        return $pdf->download($filename);
    }

    public function predict(Request $request, NeuralThreatScoringService $scoringService): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'entropy_norm' => ['required', 'numeric', 'between:0,1'],
            'dns_age_days_norm' => ['required', 'numeric', 'between:0,1'],
            'path_depth_norm' => ['required', 'numeric', 'between:0,1'],
            'suspicious_tld_score' => ['required', 'numeric', 'between:0,1'],
            'reputation_list_hits_norm' => ['required', 'numeric', 'between:0,1'],
        ]);
        $companyId = $validated['company_id'] ?? null;
        unset($validated['company_id']);

        try {
            $prediction = $scoringService->score($validated);
            $predictionRecord = Prediction::create([
                'id_ataque' => null,
                'company_id' => $companyId,
                'probabilidad' => (float) ($prediction['high_risk_probability'] ?? 0.0),
                'etiqueta_predicha' => (string) ($prediction['threat_class'] ?? 'desconocido'),
                'confianza' => (float) ($prediction['high_risk_probability'] ?? 0.0),
                'risk_score' => (int) ($prediction['risk_score'] ?? 0),
                'datos_entrada' => $validated,
                'tipo_prediccion' => 'manual_company_scoring',
                'fecha' => now(),
            ]);

            if ($companyId !== null && (int) ($prediction['risk_score'] ?? 0) >= 70) {
                Alert::create([
                    'id_ataque' => null,
                    'company_id' => $companyId,
                    'mensaje' => 'La empresa recibió una clasificación de riesgo alto desde Inteligencia.',
                    'prioridad' => ((int) ($prediction['risk_score'] ?? 0) >= 85) ? 'Critica' : 'Alta',
                    'estado' => 'Pendiente',
                    'fecha' => now(),
                    'contexto' => [
                        'source' => 'manual_scoring',
                        'prediction_id' => $predictionRecord->id_predicciones,
                        'risk_score' => (int) ($prediction['risk_score'] ?? 0),
                        'risk_level' => $prediction['risk_level'] ?? null,
                    ],
                ]);
            }
        } catch (Throwable $exception) {
            report($exception);
            return redirect()
                ->route('intel')
                ->withInput()
                ->with('intelError', 'No fue posible ejecutar la inferencia de redes neuronales.');
        }

        return redirect()
            ->route('intel')
            ->withInput()
            ->with('intelPrediction', $prediction + ['company_id' => $companyId]);
    }

    public function ingest(ThreatIngestionService $ingestionService): RedirectResponse
    {
        $companyId = request()->input('company_id') ? (int) request()->input('company_id') : null;

        try {
            $stats = $ingestionService->ingest([
                app(OpenPhishClient::class),
                app(UrlhausClient::class),
            ], 120, $companyId);
        } catch (Throwable $exception) {
            report($exception);
            return redirect()->route('intel')->with('intelError', 'Falló la ingesta OSINT para Bolivia.');
        }

        return redirect()->route('intel')->with('intelSuccess', sprintf(
            'Ingesta completada: %d procesados, %d insertados, %d alertas, %d omitidos.',
            $stats['processed'],
            $stats['inserted'],
            $stats['alerts'],
            $stats['skipped'],
        ));
    }
}
