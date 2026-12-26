<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Enums\EmailDeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateMailSettingsRequest;
use App\Models\EmailDelivery;
use App\Models\MailSetting;
use App\Models\User;
use App\Notifications\TestEmailNotification;
use App\Services\AuditLogger;
use App\Services\Mail\AccountMailer;
use App\Services\Mail\MailSettings;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One mail server serves the whole CRM, so only Super Admins may see or change it. */
class MailSettingsController extends Controller
{
    private const AUDITED = ['enabled', 'provider', 'host', 'port', 'username', 'encryption', 'from_address', 'from_name', 'test_recipient'];

    public function __construct(
        private readonly MailSettings $settings,
        private readonly AccountMailer $mailer,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);

        return ApiResponse::success($this->payload(), 'Email settings retrieved successfully.');
    }

    public function update(UpdateMailSettingsRequest $request): JsonResponse
    {
        $this->ensureReady();
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $setting = $this->settings->stored() ?? new MailSetting();
        $before = $setting->exists ? $setting->only(self::AUDITED) : null;
        $passwordChanged = filled($data['password'] ?? null);
        if (blank($data['username'] ?? null)) {
            $data['username'] = null;
            $data['password'] = null;
        } elseif (! $passwordChanged) {
            unset($data['password']);
        }

        $setting->fill([...$data, 'updated_by' => $actor->id]);
        if ($passwordChanged || $setting->isDirty(['host', 'port', 'username', 'encryption', 'from_address'])) {
            // An earlier test says nothing about the new settings.
            $setting->forceFill(['last_tested_at' => null, 'last_test_status' => null, 'last_test_error' => null]);
        }
        $setting->save();

        $this->auditLogger->log(
            action: AuditAction::MailSettingsUpdated,
            actor: $actor,
            oldValues: $before,
            newValues: [...$setting->only(self::AUDITED), 'password_changed' => $passwordChanged],
            request: $request,
        );

        return ApiResponse::success($this->payload(), 'Email settings saved.');
    }

    public function test(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);
        $this->ensureReady();
        $recipient = $request->validate(['recipient' => ['required', 'string', 'email', 'max:255']])['recipient'];

        $setting = $this->settings->active();
        $delivery = $this->mailer->sendTo($recipient, new TestEmailNotification());
        $accepted = $delivery->status === EmailDeliveryStatus::Accepted;

        $setting?->forceFill([
            'last_tested_at' => now(),
            'last_test_status' => $delivery->status->value,
            'last_test_error' => $delivery->error,
        ])->save();
        $this->auditLogger->log(
            action: $accepted ? AuditAction::MailTestSent : AuditAction::MailTestFailed,
            actor: $request->user(),
            newValues: ['recipient' => $recipient] + ($accepted ? [] : ['reason' => $delivery->error]),
            request: $request,
        );

        return $accepted
            ? ApiResponse::success($this->payload(), "The mail server accepted the test email. Check the inbox of {$recipient} to confirm that it arrived.")
            : ApiResponse::error((string) $delivery->error, 422);
    }

    private function authorizeAccess(Request $request): void
    {
        abort_unless((bool) $request->user()?->isSuperAdmin(), 403, 'Only a Super Admin can manage email settings.');
    }

    private function ensureReady(): void
    {
        abort_unless($this->settings->ready(), 409, 'The database update for email settings has not been applied yet.');
    }

    /** The password never leaves the server; only whether one is saved. @return array<string, mixed> */
    private function payload(): array
    {
        $setting = $this->settings->stored();
        $active = (bool) $setting?->enabled;

        return [
            'ready' => $this->settings->ready(),
            'delivers' => $this->settings->delivers(),
            'source' => $active ? 'crm' : 'environment',
            'environment_mailer' => (string) config('mail.default'),
            'sender' => $this->settings->sender(),
            'link_address' => (string) config('crm.frontend_url'),
            'settings' => $setting ? [
                ...$setting->only(self::AUDITED),
                'password_set' => $setting->hasPassword(),
                'last_tested_at' => $setting->last_tested_at?->toIso8601ZuluString(),
                'last_test_status' => $setting->last_test_status,
                'last_test_error' => $setting->last_test_error,
                'updated_at' => $setting->updated_at?->toIso8601ZuluString(),
            ] : null,
            'recent' => $this->settings->ready()
                ? EmailDelivery::query()->latest('id')->limit(10)->get()->map->summary()->all()
                : [],
        ];
    }
}
