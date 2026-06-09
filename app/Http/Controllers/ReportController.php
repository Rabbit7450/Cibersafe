<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Attack;
use App\Models\Collector;
use App\Models\CollectorRotation;
use App\Models\NeuralModel;
use App\Models\Prediction;
use App\Models\Ticket;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\SecurityAlertService;

class ReportController extends Controller
{
    public function __construct(private readonly SecurityAlertService $securityAlertService)
    {
    }

    public function index(Request $request)
    {
        $roleScope = auth()->user()->isAdmin() ? 'admin' : 'analyst';
        [$from, $to, $label] = $this->resolveRange($request);

        $data = $this->buildReportData($roleScope, $from, $to);

        return view('reports.index', array_merge($data, [
            'scope' => $roleScope,
            'from' => $from,
            'to' => $to,
            'rangeLabel' => $label,
        ]));
    }

    public function pdf(Request $request)
    {
        $roleScope = auth()->user()->isAdmin() ? 'admin' : 'analyst';
        [$from, $to, $label] = $this->resolveRange($request);

        $data = $this->buildReportData($roleScope, $from, $to);
        $query = $request->only(['date_from', 'date_to', 'days']);

        $this->securityAlertService->notify(
            $request,
            'reports.pdf.downloaded',
            'medium',
            'Reporte descargado en PDF',
            sprintf('Se descargó el reporte %s (%s).', $roleScope, $label),
            route('reports.index', $query),
            ['admin'],
            null,
            [
                'scope' => $roleScope,
                'range_label' => $label,
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ]
        );

        $pdf = Pdf::loadView('reports.pdf', array_merge($data, [
            'scope' => $roleScope,
            'from' => $from,
            'to' => $to,
            'rangeLabel' => $label,
        ]))->setPaper('a4', 'portrait');

        $filename = 'reporte_' . $roleScope . '_' . now()->format('Ymd_His') . '.pdf';

        return $pdf->download($filename);
    }

    public function copy(Request $request)
    {
        $roleScope = auth()->user()->isAdmin() ? 'admin' : 'analyst';
        [$from, $to, $label] = $this->resolveRange($request);

        $this->securityAlertService->notify(
            $request,
            'reports.summary.copied',
            'low',
            'Resumen de reporte copiado',
            sprintf('Se copió el resumen del reporte %s (%s).', $roleScope, $label),
            route('reports.index', $request->only(['date_from', 'date_to', 'days'])),
            ['admin'],
            null,
            [
                'scope' => $roleScope,
                'range_label' => $label,
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ]
        );

        return response()->json(['status' => 'ok']);
    }

    private function resolveRange(Request $request): array
    {
        $preset = (int) $request->input('days', 30);
        $fromInput = $request->input('date_from');
        $toInput = $request->input('date_to');

        if (in_array($preset, [7, 30, 90], true) && ! $fromInput && ! $toInput) {
            $to = now()->endOfDay();
            $from = now()->subDays($preset)->startOfDay();

            return [$from, $to, "Últimos {$preset} días"];
        }

        try {
            $from = $fromInput ? Carbon::createFromFormat('Y-m-d', $fromInput)->startOfDay() : now()->subDays(30)->startOfDay();
            $to = $toInput ? Carbon::createFromFormat('Y-m-d', $toInput)->endOfDay() : now()->endOfDay();

            if ($from->gt($to)) {
                return [now()->subDays(30)->startOfDay(), now()->endOfDay(), 'Últimos 30 días'];
            }

            $label = $fromInput || $toInput
                ? 'Rango personalizado'
                : 'Últimos 30 días';

            return [$from, $to, $label];
        } catch (\Throwable $e) {
            return [now()->subDays(30)->startOfDay(), now()->endOfDay(), 'Últimos 30 días'];
        }
    }

    private function buildReportData(string $scope, Carbon $from, Carbon $to): array
    {
        $base = [
            'totalAttacks' => Attack::whereBetween('fecha_detectada', [$from, $to])->count(),
            'totalAlerts' => Alert::whereBetween('fecha', [$from, $to])->count(),
            'totalPredictions' => Prediction::whereBetween('fecha', [$from, $to])->count(),
            'topAttackTypes' => Attack::select('tipo_ataque', DB::raw('COUNT(*) as total'))
                ->whereBetween('fecha_detectada', [$from, $to])
                ->groupBy('tipo_ataque')
                ->orderByDesc('total')
                ->limit(8)
                ->get(),
            'topSources' => Attack::with('source')
                ->whereBetween('fecha_detectada', [$from, $to])
                ->whereNotNull('id_fuente')
                ->select('id_fuente', DB::raw('COUNT(*) as total'))
                ->groupBy('id_fuente')
                ->orderByDesc('total')
                ->limit(8)
                ->get(),
            'recentAttacks' => Attack::with(['ip', 'source'])
                ->whereBetween('fecha_detectada', [$from, $to])
                ->orderByDesc('fecha_detectada')
                ->limit(10)
                ->get(),
            'recentAlerts' => Alert::with('attack')
                ->whereBetween('fecha', [$from, $to])
                ->orderByDesc('fecha')
                ->limit(10)
                ->get(),
            'recentPredictions' => Prediction::with('attack')
                ->whereBetween('fecha', [$from, $to])
                ->orderByDesc('fecha')
                ->limit(10)
                ->get(),
            'latestModel' => NeuralModel::orderByDesc('fecha_entrenamiento')->first(),
        ];

        if ($scope === 'admin') {
            return array_merge($base, [
                'totalUsers' => User::count(),
                'totalCollectors' => Collector::count(),
                'activeCollectors' => Collector::where('active', true)->count(),
                'totalRotations' => CollectorRotation::whereBetween('created_at', [$from, $to])->count(),
                'collectorRotations' => CollectorRotation::with(['collector', 'user'])
                    ->whereBetween('created_at', [$from, $to])
                    ->orderByDesc('created_at')
                    ->limit(8)
                    ->get(),
                'ticketStatusCounts' => Ticket::select('status', DB::raw('COUNT(*) as total'))
                    ->groupBy('status')
                    ->orderByDesc('total')
                    ->get(),
                'ticketPriorityCounts' => Ticket::select('priority', DB::raw('COUNT(*) as total'))
                    ->groupBy('priority')
                    ->orderByDesc('total')
                    ->get(),
                'openTickets' => Ticket::whereIn('status', ['open', 'in_progress'])->count(),
                'recentTickets' => Ticket::with(['creator', 'assignee'])
                    ->orderByDesc('created_at')
                    ->limit(10)
                    ->get(),
                'userRoleCounts' => User::select('role', DB::raw('COUNT(*) as total'))
                    ->groupBy('role')
                    ->orderByDesc('total')
                    ->get(),
                'alertStateCounts' => Alert::select('estado', DB::raw('COUNT(*) as total'))
                    ->whereBetween('fecha', [$from, $to])
                    ->groupBy('estado')
                    ->orderByDesc('total')
                    ->get(),
                'attackRiskCounts' => Attack::select('nivel_riesgo', DB::raw('COUNT(*) as total'))
                    ->whereBetween('fecha_detectada', [$from, $to])
                    ->groupBy('nivel_riesgo')
                    ->orderByDesc('total')
                    ->get(),
            ]);
        }

        return array_merge($base, [
            'openTickets' => Ticket::whereIn('status', ['open', 'in_progress'])->count(),
            'recentTickets' => Ticket::with(['creator', 'assignee'])
                ->whereIn('status', ['open', 'in_progress'])
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(),
            'alertStateCounts' => Alert::select('estado', DB::raw('COUNT(*) as total'))
                ->whereBetween('fecha', [$from, $to])
                ->groupBy('estado')
                ->orderByDesc('total')
                ->get(),
            'attackRiskCounts' => Attack::select('nivel_riesgo', DB::raw('COUNT(*) as total'))
                ->whereBetween('fecha_detectada', [$from, $to])
                ->groupBy('nivel_riesgo')
                ->orderByDesc('total')
                ->get(),
            'topPredictions' => Prediction::select('etiqueta_predicha', DB::raw('COUNT(*) as total'))
                ->whereBetween('fecha', [$from, $to])
                ->groupBy('etiqueta_predicha')
                ->orderByDesc('total')
                ->limit(8)
                ->get(),
        ]);
    }
}
