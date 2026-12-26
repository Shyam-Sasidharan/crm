<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AccountActivatedNotification extends AccountNotification
{
    public function __construct(public readonly string $organizationName)
    {
    }

    public function type(): string
    {
        return 'activation';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->email(
            'Your account is active',
            'Your account is active',
            $notifiable->name,
            [
                "Your email address is confirmed and your {$this->organizationName} account is ready.",
                "Sign in with {$notifiable->email} and the password you just chose.",
            ],
            ['Sign in', $this->frontendUrl('/login')],
            ['If you did not activate this account, contact your administrator straight away.'],
        );
    }
}
