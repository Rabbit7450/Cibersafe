<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;

class SecurityActivityNotification extends Notification
{
    use Queueable;

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        private readonly string $title,
        private readonly string $message,
        private readonly string $url,
        private readonly string $event,
        private readonly string $severity,
        private readonly array $context = [],
    ) {
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];

        // enable mail notifications if user has email
        if (! empty($notifiable->email ?? null)) {
            $channels[] = 'mail';
        }

        // enable slack if webhook configured
        if (config('notifications.slack.enabled', false) && config('notifications.slack.webhook')) {
            $channels[] = 'slack';
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'event' => $this->event,
            'severity' => $this->severity,
            'context' => $this->context,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->line($this->message)
            ->action('Ver evento', url($this->url))
            ->line('Detalles:')
            ->with(['context' => $this->context]);
    }

    public function toSlack(object $notifiable): SlackMessage
    {
        $msg = (new SlackMessage)
            ->content($this->title . ' - ' . $this->message)
            ->attachment(function ($attachment) {
                $attachment->fields($this->context);
            });

        return $msg;
    }
}
