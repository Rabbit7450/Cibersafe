<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Attack;
use App\Models\IpAddress;
use App\Models\IntelligenceSource;
use App\Models\NeuralModel;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $summary = Cache::remember('dashboard.summary.v1', 60, function () {
            $ticketsQuery = Ticket::query();

            return [
                'stats' => [
                    'ataques' => Attack::count(),
                    'alertas' => Alert::count(),
                    'modelos' => NeuralModel::count(),
                    'fuentes' => IntelligenceSource::count(),
                    'usuarios' => User::count(),
                    'ips' => IpAddress::count(),
                    'tickets_abiertos' => (clone $ticketsQuery)->where('status', 'open')->count(),
                    'tickets_en_progreso' => (clone $ticketsQuery)->where('status', 'in_progress')->count(),
                    'tickets_resueltos' => (clone $ticketsQuery)->whereIn('status', ['resolved', 'closed'])->count(),
                    'tickets_vencidos' => (clone $ticketsQuery)
                        ->whereNotIn('status', ['resolved', 'closed'])
                        ->whereNotNull('due_at')
                        ->where('due_at', '<', now())
                        ->count(),
                ],
                'roleCounts' => [
                    'administradores' => User::role('admin')->count(),
                    'analistas' => User::role('analyst')->count(),
                ],
                'lastAttacks' => Attack::recent(5),
                'lastAlerts' => Alert::recent(5),
            ];
        });

        return view('dashboard', [
            'role' => $user->role,
            'userName' => $user->name ?? $user->email,
            'isAdmin' => $user->isAdmin(),
            'isAnalyst' => $user->isAnalyst(),
            'profileTwoFactorEnabled' => ! empty($user->two_factor_secret) && ! empty($user->two_factor_confirmed_at),
            'lastUpdatedAt' => now(),
            'stats' => $summary['stats'],
            'roleCounts' => $summary['roleCounts'],
            'lastAttacks' => $summary['lastAttacks'],
            'lastAlerts' => $summary['lastAlerts'],
        ]);
    }
}

