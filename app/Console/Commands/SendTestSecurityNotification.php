<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Notifications\SecurityActivityNotification;
use Illuminate\Support\Facades\Notification;

class SendTestSecurityNotification extends Command
{
    protected $signature = 'security:notify-test {--email= : send to this email instead of auto-detected admin}';
    protected $description = 'Send a test security notification to an admin/analyst user (database/mail/slack)';

    public function handle(): int
    {
        $email = $this->option('email');

        if ($email) {
            $user = User::firstOrCreate(['email' => $email], [
                'name' => 'Test Admin',
                'password' => bcrypt(bin2hex(random_bytes(8))),
                'role' => 'admin',
            ]);
        } else {
            $user = User::where('role', 'admin')->orWhere('role', 'analyst')->first();
            if (! $user) {
                $this->error('No admin/analyst user found. Create one or use --email to provide a recipient.');
                return 1;
            }
        }

        $notification = new SecurityActivityNotification(
            'Prueba de notificación de seguridad',
            'Este es un mensaje de prueba generado por security:notify-test',
            '/',
            'test_notification',
            'low',
            ['sample' => 'data']
        );

        Notification::send($user, $notification);

        $this->info('Notification sent to user: ' . $user->email);

        return 0;
    }
}
