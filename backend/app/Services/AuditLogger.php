<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuditLogger
{
    /**
     * Keys that must never appear in audit logs.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'invitation_token',
        'invitation_token_hash',
        'api_token',
        'secret',
        'smtp_password',
        'cookie',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(
        AuditAction|string $action,
        ?User $actor = null,
        ?Model $subject = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $organizationId = null,
        ?Request $request = null,
    ): AuditLog {
        $request ??= request();

        $resolvedOrgId = $organizationId
            ?? ($subject !== null && isset($subject->organization_id) ? $subject->organization_id : null)
            ?? $actor?->organization_id;

        return AuditLog::query()->create([
            'organization_id' => $resolvedOrgId,
            'user_id' => $actor?->id,
            'action' => $action instanceof AuditAction ? $action->value : $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'old_values' => $oldValues !== null ? $this->sanitize($oldValues) : null,
            'new_values' => $newValues !== null ? $this->sanitize($newValues) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Rate-limited failed login logging to prevent audit log flooding.
     */
    public function logFailedLogin(string $email, Request $request): void
    {
        $normalizedEmail = mb_strtolower(trim($email));
        $throttleKey = 'audit:failed_login:'.sha1($normalizedEmail.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            return;
        }

        RateLimiter::hit($throttleKey, 300);

        $this->log(
            action: AuditAction::AuthLoginFailed,
            actor: null,
            subject: null,
            oldValues: null,
            newValues: [
                'email' => $normalizedEmail,
                'reason' => 'invalid_credentials',
            ],
            organizationId: null,
            request: $request,
        );
    }

    /**
     * Recursively redact sensitive keys before writing to JSONB.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function sanitize(array $values): array
    {
        $sanitized = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(mb_strtolower($key), self::REDACTED_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize($value);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }
}
