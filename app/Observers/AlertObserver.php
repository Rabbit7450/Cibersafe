<?php

namespace App\Observers;

use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\Ticket;
use App\Models\User;
use App\Support\SecurityAlertService;
use Illuminate\Support\Arr;

class AlertObserver
{
    public function created(Alert $alert): void
    {
        // choose a creator (prefer admin) to satisfy ticket FK
        $creator = User::query()->where('role', UserRole::Admin->value)->first() ?? User::first();

        // assign to an analyst if available
        $assignee = User::query()->where('role', UserRole::Analyst->value)->inRandomOrder()->first();

        $priority = 'medium';
        $rawPriority = strtolower((string) ($alert->prioridad ?? ''));
        if (str_contains($rawPriority, 'crit')) {
            $priority = 'critical';
        } elseif (str_contains($rawPriority, 'alta')) {
            $priority = 'high';
        }

        $title = 'Alerta automática: ' . mb_strimwidth((string) ($alert->mensaje ?? 'Alerta sin mensaje'), 0, 140, '...');

        $ticket = Ticket::create([
            'created_by' => $creator?->id ?? 1,
            'assigned_to' => $assignee?->id,
            'title' => $title,
            'category' => 'security',
            'priority' => $priority,
            'status' => 'open',
            'description' => $this->buildDescription($alert),
        ]);

        // Notify admins and analysts about the new ticket
        try {
            app(SecurityAlertService::class)->notify(
                request(),
                'alerts.ticket_created',
                $priority === 'critical' ? 'high' : 'medium',
                'Ticket creado desde alerta automática',
                sprintf('Se creó el ticket #%d para la alerta id=%s', $ticket->id, $alert->getKey()),
                route('tickets.show', $ticket->id),
                [UserRole::Admin->value, UserRole::Analyst->value],
                null,
                [
                    'alert_id' => $alert->getKey(),
                    'ticket_id' => $ticket->id,
                    'alert_priority' => $alert->prioridad ?? null,
                    'attack_id' => $alert->id_ataque ?? null,
                ]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function buildDescription(Alert $alert): string
    {
        $parts = [];
        $parts[] = 'Mensaje: ' . ($alert->mensaje ?? 'N/A');
        $parts[] = 'Prioridad: ' . ($alert->prioridad ?? 'N/A');
        if ($attackId = $alert->id_ataque ?? null) {
            $parts[] = 'Ataque relacionado: ' . $attackId;
        }
        if ($context = $alert->contexto ?? null) {
            $parts[] = 'Contexto: ' . json_encode(Arr::wrap($context));
        }

        return implode("\n\n", $parts);
    }
}
