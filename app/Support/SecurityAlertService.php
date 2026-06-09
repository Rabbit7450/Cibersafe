<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\SecurityActivityNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class SecurityAlertService
{
    public function __construct(private readonly SecurityEventLogger $logger)
    {
    }

    /**
     * @param array<int, string> $roles
     * @param array<string, mixed> $context
     */
    public function notify(
        Request $request,
        string $event,
        string $severity,
        string $title,
        string $message,
        string $url,
        array $roles = [UserRole::Admin->value],
        ?int $excludeUserId = null,
        array $context = [],
    ): void {
        $actorId = $request->user()?->getAuthIdentifier();

        $payload = array_merge($context, [
            'title' => $title,
            'message' => $message,
            'url' => $url,
            'actor_id' => $actorId,
            'actor_name' => $request->user()?->name,
            'actor_role' => $request->user()?->role?->value ?? $request->user()?->role,
        ]);

        // include company context when available
        $companyId = $request->input('company_id') ?? $request->user()?->company?->id;
        if ($companyId) {
            $company = \App\Models\Company::find($companyId);
            if ($company) {
                $payload['company_id'] = $company->id;
                $payload['company_name'] = $company->name;
            }
        }

        $this->logger->log(
            $event,
            $severity,
            is_int($actorId) ? $actorId : null,
            $request->ip(),
            $request->route()?->getName(),
            $request->method(),
            $payload,
        );

        $recipients = User::query()
            ->whereIn('role', $roles)
            ->when($excludeUserId !== null, fn ($query) => $query->whereKeyNot($excludeUserId))
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new SecurityActivityNotification(
            $title,
            $message,
            $url,
            $event,
            $severity,
            $payload,
        ));
    }
}
