<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class TestEmailNotification extends AccountNotification
{
    public function type(): string
    {
        return 'test';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->email(
            'Test email from your CRM',
            'Your email settings work',
            null,
            ['If you can read this in your inbox, the CRM can deliver email with the saved settings.'],
            null,
            ['Sent from Settings, Email / SMTP, on '.now()->timezone((string) config('crm.defaults.timezone'))->format('d M Y, h:i A T').'.'],
        );
    }
}
