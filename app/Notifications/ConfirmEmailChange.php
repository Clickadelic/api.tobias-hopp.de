<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmEmailChange extends Notification
{
    public function __construct(public string $confirmationUrl) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Neue E-Mail-Adresse bestätigen')
            ->line('Bitte bestätige die neue E-Mail-Adresse für dein Konto.')
            ->action('E-Mail-Adresse bestätigen', $this->confirmationUrl)
            ->line('Dieser Link läuft in 60 Minuten ab. Falls du die Änderung nicht angefordert hast, ignoriere diese Nachricht.');
    }
}
