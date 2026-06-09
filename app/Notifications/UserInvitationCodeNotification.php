<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitationCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $recipientName,
        private readonly string $code,
        private readonly string $expiresAt,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Código de verificación para alta de usuario')
            ->markdown('emails.user-invitation-code', [
                'recipientName' => $this->recipientName,
                'code' => $this->code,
                'expiresAt' => $this->expiresAt,
            ]);
    }
}