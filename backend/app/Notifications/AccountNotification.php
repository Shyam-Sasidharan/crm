<?php

namespace App\Notifications;

use App\Services\Mail\MailSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Shared branding, sender and mail server for every account email. */
abstract class AccountNotification extends Notification
{
    /** Short name stored with the delivery record. */
    abstract public function type(): string;

    abstract public function toMail(object $notifiable): MailMessage;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  list<string>  $lines
     * @param  array{0: string, 1: string}|null  $action  Button label and address.
     * @param  list<string>  $notes  Small print under the button.
     */
    protected function email(string $subject, string $heading, ?string $name, array $lines, ?array $action = null, array $notes = []): MailMessage
    {
        $settings = app(MailSettings::class);
        $sender = $settings->sender();

        return (new MailMessage())
            ->mailer($settings->mailer())
            ->from($sender['address'], $sender['name'])
            ->subject($subject)
            ->view(['emails.account', 'emails.account-text'], [
                'brand' => (string) config('crm.default_organization_name'),
                'subject' => $subject,
                'heading' => $heading,
                'name' => $name,
                'lines' => $lines,
                'action' => $action,
                'notes' => $notes,
            ]);
    }

    /** @param  array<string, string|int>  $query */
    protected function frontendUrl(string $path, array $query = []): string
    {
        $url = rtrim((string) config('crm.frontend_url'), '/').$path;

        return $query === [] ? $url : $url.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
