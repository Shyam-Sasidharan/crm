<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends AccountNotification
{
    public function __construct(public readonly string $token)
    {
    }

    public function type(): string
    {
        return 'password_reset';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expire = (int) config('auth.passwords.users.expire', 60);

        return $this->email(
            'Reset your CRM password',
            'Reset your password',
            $notifiable->name,
            ['We received a request to reset the password for your account.'],
            ['Reset password', $this->frontendUrl('/reset-password', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()])],
            [
                "This link works once and expires in {$expire} minutes.",
                'If you did not ask for this, you can ignore this email. Your password stays the same.',
            ],
        );
    }
}
