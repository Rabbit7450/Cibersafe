<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserCredentialsNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $password,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Credenciales de acceso a Cibersafe')
            ->markdown('emails.user-credentials', [
                'name' => (string) data_get($notifiable, 'name', 'Usuario'),
                'email' => (string) data_get($notifiable, 'email', ''),
                'password' => $this->password,
            ]);
    }
}