<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Str;

class SendUserInvitationAction
{
    public function __construct(private readonly AuditLogger $auditLogger)
    {
    }

    public function execute(User $user, ?User $actor = null): void
    {
        $plainToken = Str::random(64);
        $expiresInHours = (int) config('crm.auth.invitation_expire_hours', 48);

        $user->forceFill([
            'invitation_token_hash' => hash('sha256', $plainToken),
            'invitation_sent_at' => now(),
            'invitation_expires_at' => now()->addHours($expiresInHours),
        ])->save();

        $orgName = $user->organization?->name ?? (string) config('app.name');

        $user->notify(new UserInvitationNotification($plainToken, $orgName, $expiresInHours));

        $this->auditLogger->log(
            action: AuditAction::UserInvitationSent,
            actor: $actor,
            subject: $user,
            newValues: [
                'email' => $user->email,
                'expires_in_hours' => $expiresInHours,
            ],
            organizationId: $user->organization_id,
        );
    }
}
