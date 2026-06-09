<?php

namespace App\Console\Commands;

use App\Models\Attack;
use App\Models\Alert;
use App\Models\Collector;
use App\Models\CollectorRotation;
use App\Models\NeuralModel;
use App\Models\Prediction;
use App\Models\Ticket;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ExportReports extends Command
{
    protected $signature = 'reports:export {--days=1 : Dias hacia atrás para el reporte}';
    protected $description = 'Genera y guarda reportes PDF programados para administradores';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $to = Carbon::now()->endOfDay();
        $from = Carbon::now()->subDays($days)->startOfDay();

        $this->info(sprintf('Generando reporte para %s → %s', $from->toDateString(), $to->toDateString()));

        $data = [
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

        $pdf = Pdf::loadView('reports.pdf', array_merge($data, [
            'scope' => 'admin',
            'from' => $from,
            'to' => $to,
            'rangeLabel' => sprintf('Últimos %d días', $days),
        ]))->setPaper('a4', 'portrait');

        $filename = 'reporte_admin_' . now()->format('Ymd_His') . '.pdf';
        $path = 'reports/' . $filename;

        Storage::disk('local')->put($path, $pdf->output());

        $this->info('Reporte guardado en storage/app/' . $path);

        return self::SUCCESS;
    }
}
