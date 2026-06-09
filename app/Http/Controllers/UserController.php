<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\UserCredentialsNotification;
use App\Notifications\UserInvitationCodeNotification;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Throwable;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
        $this->middleware('throttle:admin-critical')->except(['index', 'show']);
        $this->middleware('password.confirm')->except(['index', 'show']);
    }

    public function index()
    {
        $users = User::latest()->paginate(10);

        return view('users.index', compact('users'));
    }

    public function create()
    {
        $roles = User::assignableRolesFor($this->currentUser());

        $companies = \App\Models\Company::orderBy('name')->pluck('name', 'id')->toArray();

        return view('users.create', compact('roles', 'companies'));
    }

    public function store(Request $request)
    {
        $actor = $this->currentUser();
        $assignable = User::assignableRolesFor($actor);
        $assignableValues = array_map(static fn (UserRole $r) => $r->value, $assignable);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('user_invitations', 'email')->whereNull('completed_at'),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'role' => ['required', Rule::in($assignableValues)],
            'company_id' => ['nullable', 'exists:companies,id'],
        ]);

        try {
            $invitation = DB::transaction(function () use ($validated, $actor): UserInvitation {
                $verificationCode = $this->generateVerificationCode();

                $invitation = UserInvitation::create([
                    'created_by_id' => $actor->id,
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'phone' => $validated['phone'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'birth_date' => $validated['birth_date'] ?? null,
                    'role' => $validated['role'],
                    'verification_code_hash' => Hash::make($verificationCode),
                    'verification_code_sent_at' => now(),
                    'verification_code_expires_at' => now()->addMinutes(15),
                ]);

                Notification::route('mail', $validated['email'])->notify(
                    new UserInvitationCodeNotification(
                        $validated['name'],
                        $verificationCode,
                        $invitation->verification_code_expires_at->format('d/m/Y H:i')
                    )
                );

                return $invitation;
            });

            $this->auditLogger->log(
                $request,
                'users.invitation.created',
                'user_invitation',
                $invitation->id,
                null,
                [
                    'name' => $invitation->name,
                    'email' => $invitation->email,
                    'phone' => $invitation->phone,
                    'role' => $invitation->role,
                    'verification_code_expires_at' => optional($invitation->verification_code_expires_at)->toDateTimeString(),
                ]
            );

            return redirect()
                ->route('users.invitations.show', $invitation)
                ->with('success', 'Se envió un código de verificación al correo indicado.');
        } catch (Throwable $exception) {
            report($exception);

            return back()
                ->withInput()
                ->withErrors(['error' => 'No se pudo enviar el correo de verificación. Intenta nuevamente.']);
        }
    }

    public function showInvitation(UserInvitation $invitation)
    {
        return view('users.confirm-invitation', compact('invitation'));
    }

    public function resendInvitationCode(Request $request, UserInvitation $invitation)
    {
        if ($invitation->completed_at !== null) {
            return redirect()->route('users.index')->withErrors(['error' => 'Esta invitación ya fue procesada.']);
        }

        try {
            DB::transaction(function () use ($invitation): void {
                $verificationCode = $this->generateVerificationCode();

                $invitation->update([
                    'verification_code_hash' => Hash::make($verificationCode),
                    'verification_code_sent_at' => now(),
                    'verification_code_expires_at' => now()->addMinutes(15),
                ]);

                Notification::route('mail', $invitation->email)->notify(
                    new UserInvitationCodeNotification(
                        $invitation->name,
                        $verificationCode,
                        $invitation->verification_code_expires_at->format('d/m/Y H:i')
                    )
                );
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['error' => 'No se pudo reenviar el código de verificación.']);
        }

        return back()->with('success', 'Se reenvió el código de verificación al correo del usuario.');
    }

    public function confirmInvitation(Request $request, UserInvitation $invitation)
    {
        if ($invitation->completed_at !== null) {
            return redirect()->route('users.index')->withErrors(['error' => 'Esta invitación ya fue procesada.']);
        }

        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        if ($invitation->verification_code_expires_at === null || now()->greaterThan($invitation->verification_code_expires_at)) {
            return back()->withErrors(['code' => 'El código ya expiró. Reenvía uno nuevo.']);
        }

        if (! Hash::check($validated['code'], $invitation->verification_code_hash)) {
            return back()->withErrors(['code' => 'El código ingresado no coincide.']);
        }

        if (User::where('email', $invitation->email)->exists()) {
            return back()->withErrors(['error' => 'Ya existe un usuario con ese correo.']);
        }

        $generatedPassword = $this->generateUserPassword();

        $createdUser = DB::transaction(function () use ($invitation, $generatedPassword): User {
            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'address' => $invitation->address,
                'birth_date' => $invitation->birth_date,
                'password' => $generatedPassword,
                'role' => $invitation->role,
                'email_verified_at' => now(),
            ]);

            $invitation->update([
                'user_id' => $user->id,
                'verified_at' => now(),
                'completed_at' => now(),
            ]);

            $user->notify(new UserCredentialsNotification($generatedPassword));

            return $user;
        });

        $this->auditLogger->log(
            $request,
            'users.invitation.confirmed',
            'user',
            $createdUser->id,
            null,
            [
                'name' => $createdUser->name,
                'email' => $createdUser->email,
                'phone' => $createdUser->phone,
                'role' => $createdUser->role,
            ]
        );

        return redirect()->route('users.index')->with('success', 'Usuario confirmado, creado y credenciales enviadas por correo.');
    }

    public function show(User $user)
    {
        return view('users.show', compact('user'));
    }

    public function edit(User $user)
    {
        $this->authorizeUserManagement($user);

        $roles = User::assignableRolesFor($this->currentUser());
        $companies = \App\Models\Company::orderBy('name')->pluck('name', 'id')->toArray();

        return view('users.edit', compact('user', 'roles', 'companies'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeUserManagement($user);

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $user->address,
            'birth_date' => $user->birth_date,
            'role' => $user->role,
        ];

        if ($request->input('password') === '') {
            $request->merge(['password' => null]);
        }

        if ($request->input('birth_date') === '') {
            $request->merge(['birth_date' => null]);
        }

        $actor = $this->currentUser();
        $assignable = User::assignableRolesFor($actor);
        $assignableValues = array_map(static fn (UserRole $r) => $r->value, $assignable);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'password' => ['nullable', 'string', Password::defaults()],
            'role' => ['required', Rule::in($assignableValues)],
            'company_id' => ['nullable', 'exists:companies,id'],
        ]);

        $newRole = UserRole::from($validated['role']);

        if ($this->isAttemptingSelfDemotion($actor, $user, $newRole)) {
            return redirect()
                ->route('users.edit', $user)
                ->withErrors(['error' => 'No puedes quitarte tu propio rol de administrador.']);
        }

        if ($this->isDemotingLastAdmin($user, $newRole)) {
            return redirect()
                ->route('users.edit', $user)
                ->withErrors(['error' => 'No puedes cambiar el rol del último administrador activo.']);
        }

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'birth_date' => $validated['birth_date'] ?? null,
            'role' => $validated['role'],
            'company_id' => $validated['company_id'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $data['password'] = $validated['password'];
        }

        $user->update($data);

        $this->auditLogger->log(
            $request,
            'users.update',
            'user',
            $user->id,
            $before,
            [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'password_changed' => ! empty($validated['password']),
            ]
        );

        return redirect()->route('users.index')->with('success', 'Usuario actualizado exitosamente.');
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorizeUserManagement($user);

        $before = [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];

        if (auth()->id() === $user->id) {
            return redirect()->route('users.index')->withErrors(['error' => 'No puedes eliminar tu propio usuario.']);
        }

        if ($this->isLastAdmin($user)) {
            return redirect()->route('users.index')->withErrors(['error' => 'No puedes eliminar al último administrador activo.']);
        }

        $deletedId = $user->id;
        $user->delete();

        $this->auditLogger->log(
            $request,
            'users.delete',
            'user',
            $deletedId,
            $before,
            null
        );

        return redirect()->route('users.index')->with('success', 'Usuario eliminado exitosamente.');
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function authorizeUserManagement(User $target): void
    {
        if (! $target->canBeManagedBy($this->currentUser())) {
            abort(403, 'No tienes permiso para gestionar este usuario.');
        }
    }

    private function isLastAdmin(User $user): bool
    {
        return $user->role === UserRole::Admin && User::role(UserRole::Admin->value)->count() <= 1;
    }

    private function isDemotingLastAdmin(User $user, UserRole $newRole): bool
    {
        if ($newRole === UserRole::Admin) {
            return false;
        }

        return $this->isLastAdmin($user);
    }

    private function isAttemptingSelfDemotion(User $actor, User $target, UserRole $newRole): bool
    {
        return $actor->id === $target->id
            && $target->role === UserRole::Admin
            && $newRole !== UserRole::Admin;
    }

    private function generateVerificationCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    private function generateUserPassword(): string
    {
        return Str::password(16, true, true, true, false);
    }
}
