<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

class VerifyEmailNotification extends AccountNotification
{
    public const EXPIRES_IN_MINUTES = 60;

    public function type(): string
    {
        return 'verification';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->email(
            'Confirm your email address',
            'Confirm your email address',
            $notifiable->name,
            ['Please confirm that this address belongs to you. Your sign-in details do not change.'],
            ['Confirm email address', $this->verificationUrl($notifiable, self::EXPIRES_IN_MINUTES)],
            [
                'This link expires in '.self::EXPIRES_IN_MINUTES.' minutes.',
                'If you did not expect this email, you can ignore it.',
            ],
        );
    }

    /** Opens a page of the web app, which passes the signed values on to the API. */
    protected function verificationUrl(object $notifiable, int $minutes): string
    {
        $id = (string) $notifiable->getKey();
        $hash = sha1($notifiable->getEmailForVerification());
        $signed = URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), ['id' => $id, 'hash' => $hash]);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return $this->frontendUrl('/verify-email', ['id' => $id, 'hash' => $hash, ...$query]);
    }
}
