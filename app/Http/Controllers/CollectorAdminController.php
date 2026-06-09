<?php

namespace App\Http\Controllers;

use App\Models\Collector;
use App\Models\CollectorRotation;
use App\Support\SecurityAlertService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\CollectorTokenRotated;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Database\Eloquent\Builder;

class CollectorAdminController extends Controller
{
    public function __construct(private readonly SecurityAlertService $securityAlertService)
    {
    }

    public function index(Request $request)
    {
        // handle preset quick filters (7,30,90 days)
        if ($request->filled('preset')) {
            $preset = (int) $request->input('preset');
            if (in_array($preset, [7,30,90], true)) {
                $from = now()->subDays($preset)->format('Y-m-d');
                $to = now()->format('Y-m-d');
                $request->merge(['date_from' => $from, 'date_to' => $to]);
            }
        }

        // basic validation: if both dates provided ensure from <= to
        if ($request->filled('date_from') && $request->filled('date_to')) {
            try {
                $from = \Carbon\Carbon::createFromFormat('Y-m-d', $request->input('date_from'));
                $to = \Carbon\Carbon::createFromFormat('Y-m-d', $request->input('date_to'));
                if ($from->gt($to)) {
                    session()->flash('error', 'El rango de fechas es inválido: la fecha desde es posterior a la fecha hasta.');
                    // clear date filters to avoid unexpected results
                    $request->request->remove('date_from');
                    $request->request->remove('date_to');
                }
            } catch (\Exception $e) {
                session()->flash('error', 'Formato de fecha inválido. Use YYYY-MM-DD');
                $request->request->remove('date_from');
                $request->request->remove('date_to');
            }
        }

        $collectors = Collector::orderBy('id', 'desc')->get();

        $query = CollectorRotation::with(['user', 'collector'])->orderBy('created_at', 'desc');

        if ($request->filled('collector_id')) {
            $query->where('collector_id', $request->input('collector_id'));
        }

        if ($request->filled('rotated_by')) {
            // ensure rotated_by is numeric (user id)
            $rotBy = $request->input('rotated_by');
            if (!is_numeric($rotBy)) {
                session()->flash('error', 'El campo "Rotado por" debe ser un número (user id).');
                $request->request->remove('rotated_by');
            } else {
                $query->where('rotated_by', (int) $rotBy);
            }
        }

        // date range filter: date_from and date_to expected as YYYY-MM-DD
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $from = $request->filled('date_from') ? $request->input('date_from') . ' 00:00:00' : null;
            $to = $request->filled('date_to') ? $request->input('date_to') . ' 23:59:59' : null;
            if ($from && $to) {
                $query->whereBetween('created_at', [$from, $to]);
            } elseif ($from) {
                $query->where('created_at', '>=', $from);
            } elseif ($to) {
                $query->where('created_at', '<=', $to);
            }
        }

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [25,50,100], true)) $perPage = 25;
        $rotations = $query->paginate($perPage)->appends($request->except('page'));

        $companies = \App\Models\Company::orderBy('name')->get();

        return view('collectors.index', compact('collectors', 'rotations', 'companies'));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->rotationQuery($request);

        $filename = 'collector_rotations_' . date('Ymd_His') . '.csv';

        $callback = function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['id', 'collector_id', 'collector_name', 'rotated_by', 'rotated_by_email', 'note', 'created_at']);

            $query->chunk(200, function ($rows) use ($handle) {
                foreach ($rows as $r) {
                    fputcsv($handle, [
                        $r->id,
                        $r->collector_id,
                        $r->collector->name ?? null,
                        $r->rotated_by,
                        $r->user->email ?? null,
                        $r->note,
                        $r->created_at->toDateTimeString(),
                    ]);
                }
            });

            fclose($handle);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:191',
            'allowed_ips' => 'nullable|string',
        ]);

        $plain = bin2hex(random_bytes(20));
        $collector = Collector::create([
            'name' => $data['name'] ?? 'collector-' . time(),
            'token' => Hash::make($plain),
            'allowed_ips' => $data['allowed_ips'] ?? null,
            'active' => true,
            'company_id' => $request->input('company_id'),
        ]);

        $this->securityAlertService->notify(
            $request,
            'collectors.created',
            'medium',
            'Collector creado',
            'Se creó un nuevo collector con token inicial.',
            route('collectors.index'),
            ['admin'],
            null,
            [
                'collector_id' => $collector->id,
                'collector_name' => $collector->name,
            ]
        );

        return redirect()->route('collectors.index')->with('new_token', $plain)->with('new_collector', $collector->name);
    }

    public function rotate(Request $request, Collector $collector)
    {
        $plain = bin2hex(random_bytes(20));
        $collector->token = Hash::make($plain);
        $collector->save();

        // record rotation audit
        $rotation = CollectorRotation::create([
            'collector_id' => $collector->id,
            'rotated_by' => Auth::id(),
            'note' => 'Rotated via admin UI',
        ]);

        // send notification email to the acting admin (and fallback to MAIL_FROM)
        $recipient = Auth::user()->email ?? config('mail.from.address');
        try {
            Mail::to($recipient)->send(new CollectorTokenRotated($collector->name, $plain, Auth::user()?->email ?? null));
        } catch (\Throwable $e) {
            // log but don't block
            \Illuminate\Support\Facades\Log::error('Failed to send rotated token email: ' . $e->getMessage());
        }

        $this->securityAlertService->notify(
            $request,
            'collectors.rotated',
            'high',
            'Collector rotado',
            sprintf('Se rotó el token del collector %s.', $collector->name),
            route('collectors.index'),
            ['admin'],
            null,
            [
                'collector_id' => $collector->id,
                'collector_name' => $collector->name,
                'rotation_id' => $rotation->id,
            ]
        );

        return redirect()->route('collectors.index')->with('rotated_token', $plain)->with('rotated_collector', $collector->name);
    }

    public function revoke(Request $request, Collector $collector)
    {
        $collector->active = false;
        $collector->save();

        $this->securityAlertService->notify(
            $request,
            'collectors.revoked',
            'high',
            'Collector revocado',
            sprintf('Se revocó el collector %s.', $collector->name),
            route('collectors.index'),
            ['admin'],
            null,
            [
                'collector_id' => $collector->id,
                'collector_name' => $collector->name,
            ]
        );

        return redirect()->route('collectors.index')->with('success', 'Collector revoked: ' . $collector->name);
    }

    public function pdf(Request $request)
    {
        $query = $this->rotationQuery($request);
        $collectors = Collector::orderBy('id', 'desc')->get();
        $rotations = (clone $query)->limit(20)->get();
        $activeCollectors = Collector::where('active', true)->count();

        $this->securityAlertService->notify(
            $request,
            'collectors.pdf.downloaded',
            'medium',
            'Collector exportado en PDF',
            'Se descargó el reporte PDF de collectors y rotaciones.',
            route('collectors.index', $request->only(['collector_id', 'rotated_by', 'date_from', 'date_to', 'per_page'])),
            ['admin'],
            null,
            [
                'total_collectors' => $collectors->count(),
                'active_collectors' => $activeCollectors,
                'rotation_count' => $rotations->count(),
            ]
        );

        $pdf = Pdf::loadView('collectors.pdf', [
            'collectors' => $collectors,
            'rotations' => $rotations,
            'activeCollectors' => $activeCollectors,
            'totalCollectors' => $collectors->count(),
        ])->setPaper('a4', 'portrait');

        $filename = 'collectors_' . date('Ymd_His') . '.pdf';

        return $pdf->download($filename);
    }

    private function rotationQuery(Request $request): Builder
    {
        if ($request->filled('preset')) {
            $preset = (int) $request->input('preset');

            if (in_array($preset, [7, 30, 90], true)) {
                $request->merge([
                    'date_from' => now()->subDays($preset)->format('Y-m-d'),
                    'date_to' => now()->format('Y-m-d'),
                ]);
            }
        }

        if ($request->filled('date_from') && $request->filled('date_to')) {
            try {
                $from = \Carbon\Carbon::createFromFormat('Y-m-d', $request->input('date_from'));
                $to = \Carbon\Carbon::createFromFormat('Y-m-d', $request->input('date_to'));

                if ($from->gt($to)) {
                    abort(400, 'Invalid date range');
                }
            } catch (\Exception $e) {
                abort(400, 'Invalid date format');
            }
        }

        $query = CollectorRotation::with(['user', 'collector'])->orderBy('created_at', 'desc');

        if ($request->filled('collector_id')) {
            $query->where('collector_id', $request->input('collector_id'));
        }

        if ($request->filled('rotated_by')) {
            $rotBy = $request->input('rotated_by');

            if (! is_numeric($rotBy)) {
                abort(400, 'Invalid rotated_by');
            }

            $query->where('rotated_by', (int) $rotBy);
        }

        if ($request->filled('date_from') || $request->filled('date_to')) {
            $from = $request->filled('date_from') ? $request->input('date_from') . ' 00:00:00' : null;
            $to = $request->filled('date_to') ? $request->input('date_to') . ' 23:59:59' : null;

            if ($from && $to) {
                $query->whereBetween('created_at', [$from, $to]);
            } elseif ($from) {
                $query->where('created_at', '>=', $from);
            } elseif ($to) {
                $query->where('created_at', '<=', $to);
            }
        }

        return $query;
    }
}
