<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class UserInvitationNotification extends AccountNotification
{
    public function __construct(
        public readonly string $token,
        public readonly string $organizationName,
        public readonly int $expiresInHours,
    ) {
    }

    public function type(): string
    {
        return 'invitation';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brand = (string) config('crm.default_organization_name');

        return $this->email(
            "You're invited to {$this->organizationName}",
            'Set up your account',
            $notifiable->name,
            [
                $this->organizationName === $brand
                    ? "You have been invited to the {$brand} CRM."
                    : "You have been invited to join {$this->organizationName} on the {$brand} CRM.",
                'Choose a password to confirm your email address and activate your account.',
            ],
            ['Activate your account', $this->frontendUrl('/accept-invitation', ['token' => $this->token, 'email' => $notifiable->email])],
            [
                "This link works once and expires in {$this->expiresInHours} hours. A newer invitation replaces it.",
                'If you did not expect this invitation, you can ignore this email.',
            ],
        );
    }
}
