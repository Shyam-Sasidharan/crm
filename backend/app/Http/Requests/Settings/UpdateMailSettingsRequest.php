<?php

namespace App\Http\Requests\Settings;

use App\Services\Mail\MailSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMailSettingsRequest extends FormRequest
{
    public const PROVIDERS = ['gmail', 'microsoft365', 'zoho', 'custom'];

    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'provider' => ['required', Rule::in(self::PROVIDERS)],
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:500'],
            'encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'from_address' => ['required', 'string', 'email', 'max:255'],
            'from_name' => ['required', 'string', 'max:120', 'not_regex:/[\r\n]/'],
            'test_recipient' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $stored = app(MailSettings::class)->stored();

            if (! $this->filled('username')) {
                if ($this->filled('password')) {
                    $validator->errors()->add('username', 'Enter the username that belongs to this password.');
                } elseif ($this->boolean('enabled') && $this->input('provider') !== 'custom') {
                    // These providers refuse every message that arrives without a sign-in (SMTP code 530).
                    $validator->errors()->add('username', 'Enter the SMTP username. This provider only accepts email after signing in.');
                    $validator->errors()->add('password', 'Enter the SMTP password.');
                }

                return;
            }
            // A saved password must never be sent to a different server or account than the one it was entered for.
            $sameAccount = $stored?->hasPassword() && $stored->host === $this->input('host') && $stored->username === $this->input('username');
            if (! $this->filled('password') && ! $sameAccount) {
                $validator->errors()->add('password', $stored?->hasPassword()
                    ? 'Enter the password again, because the host or username changed.'
                    : 'Enter the SMTP password.');
            }
            if ($this->input('encryption') === 'none' && ! in_array($this->input('host'), ['localhost', '127.0.0.1'], true)) {
                $validator->errors()->add('encryption', 'Choose TLS or SSL. Without encryption the password would travel in readable form.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        foreach (['host', 'username', 'from_address', 'from_name', 'test_recipient'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
        // Google shows an app password as four groups of four letters; the spaces are not part of it.
        if ($this->input('provider') === 'gmail' && preg_match('/^\s*[a-z]{4}(\s+[a-z]{4}){3}\s*$/', (string) $this->input('password'))) {
            $this->merge(['password' => preg_replace('/\s+/', '', $this->input('password'))]);
        }
    }

    public function messages(): array
    {
        return ['host.regex' => 'Enter only the server name, such as smtp.example.com.'];
    }
}
