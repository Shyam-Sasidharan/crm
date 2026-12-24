<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $organizationName,
        public readonly int $expiresInHours,
    ) {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('crm.frontend_url'), '/');
        $email = urlencode((string) $notifiable->email);
        $url = "{$frontendUrl}/accept-invitation?token={$this->token}&email={$email}";

        return (new MailMessage())
            ->subject("You're invited to {$this->organizationName}")
            ->greeting('Hello '.$notifiable->name.',')
            ->line("You have been invited to join {$this->organizationName} on ".config('app.name').'.')
            ->action('Activate Your Account', $url)
            ->line("This invitation link will expire in {$this->expiresInHours} hours.")
            ->line('If you did not expect this invitation, please disregard this email.');
    }
}
