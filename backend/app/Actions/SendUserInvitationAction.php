<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\EmailDeliveryStatus;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use App\Services\AuditLogger;
use App\Services\Mail\AccountMailer;
use Illuminate\Support\Str;

class SendUserInvitationAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly AccountMailer $mailer,
    ) {
    }

    /** Replaces any earlier invitation and reports whether the email left the CRM. */
    public function execute(User $user, ?User $actor = null): EmailDelivery
    {
        $plainToken = Str::random(64);
        $expiresInHours = (int) config('crm.auth.invitation_expire_hours', 48);

        $user->forceFill([
            'invitation_token_hash' => hash('sha256', $plainToken),
            'invitation_sent_at' => now(),
            'invitation_expires_at' => now()->addHours($expiresInHours),
        ])->save();

        $orgName = $user->organization?->name ?? (string) config('crm.default_organization_name');
        $delivery = $this->mailer->send($user, new UserInvitationNotification($plainToken, $orgName, $expiresInHours));
        $accepted = $delivery->status === EmailDeliveryStatus::Accepted;

        $this->auditLogger->log(
            action: $accepted ? AuditAction::UserInvitationSent : AuditAction::UserInvitationFailed,
            actor: $actor,
            subject: $user,
            newValues: ['email' => $user->email, 'expires_in_hours' => $expiresInHours]
                + ($accepted ? [] : ['reason' => $delivery->error]),
            organizationId: $user->organization_id,
        );

        return $delivery;
    }
}
