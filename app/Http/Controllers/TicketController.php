<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Notifications\TicketActivityNotification;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
        $this->middleware('auth');
        $this->middleware('role:admin,analyst');
        $this->middleware('throttle:tickets-write')->only(['store', 'update', 'destroy', 'storeComment']);
        $this->middleware('2fa.admin')->only(['update', 'destroy', 'storeComment']);
        $this->middleware('password.confirm')->only(['update', 'destroy']);
    }

    public function index(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $query = Ticket::query()->with(['creator', 'assignee'])->latest();

        if (! $user->isAdmin()) {
            $query->where('created_by', $user->id);
        }

        $tickets = $query->paginate(12);

        return view('tickets.index', [
            'tickets' => $tickets,
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function create(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('tickets.index')->withErrors([
                'error' => 'Los administradores solo gestionan tickets, no crean solicitudes operativas.',
            ]);
        }

        return view('tickets.create');
    }

    public function store(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->role !== UserRole::Analyst) {
            abort(403, 'Solo los analistas pueden crear tickets.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:80'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'description' => ['required', 'string', 'max:4000'],
        ]);

        $ticket = Ticket::create([
            'created_by' => $user->id,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'priority' => $validated['priority'],
            'status' => 'open',
            'sla_hours' => $this->slaHoursForPriority($validated['priority']),
            'due_at' => Carbon::now()->addHours($this->slaHoursForPriority($validated['priority'])),
            'description' => $validated['description'],
        ]);

        $this->auditLogger->log(
            $request,
            'tickets.create',
            'ticket',
            $ticket->id,
            null,
            [
                'title' => $ticket->title,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
            ]
        );

        $this->notifyAdmins(
            $ticket,
            $user,
            'Nuevo ticket operativo',
            'Se creó el ticket #'.$ticket->id.' con prioridad '.strtoupper($ticket->priority).'.',
            'tickets.create'
        );

        return redirect()->route('tickets.index')->with('success', 'Ticket enviado correctamente al equipo administrador.');
    }

    public function show(Request $request, Ticket $ticket)
    {
        /** @var User $user */
        $user = $request->user();

        $this->ensureCanAccessTicket($user, $ticket);

        $ticket->loadMissing(['creator', 'assignee', 'comments.user']);

        return view('tickets.show', [
            'ticket' => $ticket,
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function update(Request $request, Ticket $ticket)
    {
        /** @var User $user */
        $user = $request->user();

        $before = [
            'status' => $ticket->status,
            'assigned_to' => $ticket->assigned_to,
            'admin_response' => $ticket->admin_response,
            'resolved_at' => $ticket->resolved_at,
            'first_response_at' => $ticket->first_response_at,
            'closed_at' => $ticket->closed_at,
        ];

        if (! $user->isAdmin()) {
            abort(403, 'Solo administradores pueden gestionar tickets.');
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
            'admin_response' => ['nullable', 'string', 'max:4000'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Admin->value)],
        ]);

        $ticket->status = $validated['status'];
        $ticket->admin_response = $validated['admin_response'] ?? null;
        $ticket->assigned_to = $validated['assigned_to'] ?? null;

        if ($ticket->first_response_at === null && filled($ticket->admin_response)) {
            $ticket->first_response_at = Carbon::now();
        }

        // Establece resolved_at solo cuando se marque como resolved por primera vez
        if ($validated['status'] === 'resolved' && $ticket->resolved_at === null) {
            $ticket->resolved_at = Carbon::now();
        }

        // Establece closed_at solo cuando se marque como closed por primera vez
        if ($validated['status'] === 'closed' && $ticket->closed_at === null) {
            $ticket->closed_at = Carbon::now();
        }

        $ticket->save();

        $this->auditLogger->log(
            $request,
            'tickets.update',
            'ticket',
            $ticket->id,
            $before,
            [
                'status' => $ticket->status,
                'assigned_to' => $ticket->assigned_to,
                'admin_response' => $ticket->admin_response,
                'resolved_at' => $ticket->resolved_at,
                'first_response_at' => $ticket->first_response_at,
                'closed_at' => $ticket->closed_at,
            ]
        );

        $this->notifyCreator(
            $ticket,
            $user,
            'Ticket actualizado',
            'El estado del ticket #'.$ticket->id.' cambió a '.str_replace('_', ' ', strtoupper($ticket->status)).'.',
            'tickets.updated'
        );

        return redirect()->route('tickets.show', $ticket)->with('success', 'Ticket actualizado correctamente.');
    }

    public function storeComment(Request $request, Ticket $ticket): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->ensureCanAccessTicket($user, $ticket);

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:3000', 'required_without:attachment'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,txt,csv,json,log', 'extensions:pdf,png,jpg,jpeg,txt,csv,json,log'],
        ]);

        $attachmentPath = null;
        $attachmentName = null;
        $attachmentMime = null;
        $attachmentSize = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store('ticket-attachments', 'local');
            $attachmentName = $file->getClientOriginalName();
            $attachmentMime = $file->getClientMimeType() ?: $file->getMimeType();
            $attachmentSize = $file->getSize();
        }

        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'message' => $validated['message'] ?? null,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
            'attachment_mime' => $attachmentMime,
            'attachment_size' => $attachmentSize,
        ]);

        if ($user->isAdmin() && $ticket->first_response_at === null) {
            $ticket->first_response_at = Carbon::now();
            $ticket->save();
        }

        $this->auditLogger->log(
            $request,
            'tickets.comment',
            'ticket',
            $ticket->id,
            null,
            [
                'comment_id' => $comment->id,
                'has_attachment' => $attachmentPath !== null,
            ]
        );

        if ($user->isAdmin()) {
            $this->notifyCreator(
                $ticket,
                $user,
                'Nuevo comentario de administración',
                'Se agregó un comentario al ticket #'.$ticket->id.'.',
                'tickets.comment.admin'
            );
        } else {
            $this->notifyAdmins(
                $ticket,
                $user,
                'Nuevo comentario de analista',
                'El analista comentó en el ticket #'.$ticket->id.'.',
                'tickets.comment.analyst'
            );
        }

        return redirect()->route('tickets.show', $ticket)->with('success', 'Comentario agregado correctamente.');
    }

    public function downloadAttachment(Request $request, Ticket $ticket, TicketComment $comment)
    {
        /** @var User $user */
        $user = $request->user();

        $this->ensureCanAccessTicket($user, $ticket);

        if ($comment->ticket_id !== $ticket->id) {
            abort(404);
        }

        if (! $comment->attachment_path || ! Storage::disk('local')->exists($comment->attachment_path)) {
            abort(404, 'Adjunto no disponible.');
        }

        $downloadName = $this->safeDownloadName($comment->attachment_name ?: basename($comment->attachment_path));
        $absolutePath = Storage::disk('local')->path($comment->attachment_path);

        return response()->download($absolutePath, $downloadName);
    }

    public function destroy(Request $request, Ticket $ticket)
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isAdmin()) {
            abort(403, 'Solo administradores pueden eliminar tickets.');
        }

        $before = [
            'title' => $ticket->title,
            'category' => $ticket->category,
            'priority' => $ticket->priority,
            'status' => $ticket->status,
            'created_by' => $ticket->created_by,
            'assigned_to' => $ticket->assigned_to,
        ];

        $deletedId = $ticket->id;
        $ticket->delete();

        $this->auditLogger->log(
            $request,
            'tickets.delete',
            'ticket',
            $deletedId,
            $before,
            null
        );

        return redirect()->route('tickets.index')->with('success', 'Ticket eliminado correctamente.');
    }

    private function ensureCanAccessTicket(User $user, Ticket $ticket): void
    {
        if (! $user->isAdmin() && ! $ticket->isOwnedBy($user)) {
            abort(403, 'No tienes permisos para ver este ticket.');
        }
    }

    private function notifyAdmins(Ticket $ticket, User $actor, string $title, string $message, string $event): void
    {
        $recipients = User::query()
            ->where('role', UserRole::Admin->value)
            ->whereKeyNot($actor->id)
            ->get();

        $this->sendTicketNotification($recipients, $title, $message, $ticket, $event);
    }

    private function notifyCreator(Ticket $ticket, User $actor, string $title, string $message, string $event): void
    {
        $creator = $ticket->creator;

        if ($creator === null || $creator->id === $actor->id) {
            return;
        }

        $this->sendTicketNotification(collect([$creator]), $title, $message, $ticket, $event);
    }

    private function sendTicketNotification(Collection $recipients, string $title, string $message, Ticket $ticket, string $event): void
    {
        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send(
            $recipients,
            new TicketActivityNotification(
                $title,
                $message,
                route('tickets.show', $ticket),
                $ticket->id,
                $event
            )
        );
    }

    private function slaHoursForPriority(string $priority): int
    {
        return match ($priority) {
            'critical' => 4,
            'high' => 8,
            'medium' => 24,
            default => 48,
        };
    }

    private function safeDownloadName(string $name): string
    {
        $normalized = trim(Str::of($name)->replaceMatches('/[\r\n\t]/', ' ')->toString());

        if ($normalized === '') {
            return 'adjunto';
        }

        return Str::limit($normalized, 180, '');
    }
}
