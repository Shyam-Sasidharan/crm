<?php

namespace App\Services\Mail;

use App\Models\MailSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Decides which mail server the CRM uses: the one saved in Settings when it is switched on,
 * otherwise the MAIL_* values of the server's environment file.
 */
class MailSettings
{
    private const MAILER = 'crm';

    private ?bool $ready = null;

    /** False until the mail tables have been migrated. The CRM keeps working without them. */
    public function ready(): bool
    {
        return $this->ready ??= Schema::hasTable('mail_settings') && Schema::hasTable('email_deliveries');
    }

    public function stored(): ?MailSetting
    {
        return $this->ready() ? MailSetting::query()->orderBy('id')->first() : null;
    }

    public function active(): ?MailSetting
    {
        $setting = $this->stored();

        return $setting?->enabled ? $setting : null;
    }

    /** Registers the saved server and returns its mailer name, or the environment's default mailer. */
    public function mailer(): string
    {
        $setting = $this->active();
        if (! $setting) {
            return (string) config('mail.default');
        }

        config(['mail.mailers.'.self::MAILER => [
            'transport' => 'smtp',
            'scheme' => $setting->encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $setting->host,
            'port' => $setting->port,
            'username' => $setting->username,
            'password' => $setting->password,
            // "tls" refuses to continue unencrypted when the server does not offer STARTTLS.
            'require_tls' => $setting->encryption === 'tls',
            'auto_tls' => $setting->encryption !== 'none',
            'timeout' => (int) config('crm.mail.timeout', 15),
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ]]);
        Mail::purge(self::MAILER);

        return self::MAILER;
    }

    /** @return array{address: string, name: string} */
    public function sender(): array
    {
        $setting = $this->active();

        return [
            'address' => $setting->from_address ?? (string) config('mail.from.address'),
            'name' => $setting->from_name ?? (string) config('mail.from.name'),
        ];
    }

    /** False when mail would only be written to a log or kept in memory. */
    public function delivers(): bool
    {
        if ($this->active()) {
            return true;
        }
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return ! in_array($transport, ['log', 'array', null], true);
    }
}
