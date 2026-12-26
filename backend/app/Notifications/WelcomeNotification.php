<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** For people whose administrator set their first password. Invited people get the invitation instead. */
class WelcomeNotification extends VerifyEmailNotification
{
    private const LINK_HOURS = 48;

    public function __construct(public readonly string $organizationName)
    {
    }

    public function type(): string
    {
        return 'welcome';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->email(
            "Welcome to {$this->organizationName}",
            "Welcome to {$this->organizationName}",
            $notifiable->name,
            [
                "An account has been created for you with {$notifiable->email}.",
                'Your administrator will give you your first password. Please change it after you sign in.',
                'First, please confirm that this email address belongs to you.',
            ],
            ['Confirm email address', $this->verificationUrl($notifiable, self::LINK_HOURS * 60)],
            [
                'This link expires in '.self::LINK_HOURS.' hours.',
                'Sign in at '.$this->frontendUrl('/login'),
            ],
        );
    }
}
