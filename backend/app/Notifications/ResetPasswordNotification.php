<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token)
    {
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
        $email = urlencode((string) $notifiable->getEmailForPasswordReset());
        $url = "{$frontendUrl}/reset-password?token={$this->token}&email={$email}";
        $expire = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage())
            ->subject('Reset Your CRM Password')
            ->greeting('Hello '.$notifiable->name.',')
            ->line('We received a request to reset the password for your account.')
            ->action('Reset Password', $url)
            ->line("This password reset link will expire in {$expire} minutes.")
            ->line('If you did not request a password reset, no further action is required.');
    }
}
