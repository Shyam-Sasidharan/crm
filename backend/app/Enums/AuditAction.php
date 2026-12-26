<?php

namespace App\Enums;

enum AuditAction: string
{
    case AuthLoginSucceeded = 'auth.login.succeeded';
    case AuthLoginFailed = 'auth.login.failed';
    case AuthLogout = 'auth.logout';
    case AuthPasswordChanged = 'auth.password.changed';
    case AuthPasswordResetRequested = 'auth.password.reset_requested';
    case AuthPasswordResetCompleted = 'auth.password.reset_completed';
    case AuthEmailVerified = 'auth.email.verified';
    case AuthInvitationAccepted = 'auth.invitation.accepted';

    case OrganizationCreated = 'organization.created';
    case OrganizationUpdated = 'organization.updated';
    case OrganizationStatusChanged = 'organization.status_changed';

    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserStatusChanged = 'user.status_changed';
    case UserRoleChanged = 'user.role_changed';
    case UserInvitationSent = 'user.invitation_sent';
    case UserInvitationFailed = 'user.invitation_failed';
    case UserInvitationRevoked = 'user.invitation_revoked';
    case UserVerificationSent = 'user.verification_sent';
    case UserVerificationFailed = 'user.verification_failed';

    case ProfileUpdated = 'profile.updated';
    case ProfileAvatarUpdated = 'profile.avatar_updated';
    case ProfileAvatarDeleted = 'profile.avatar_deleted';

    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case RolePermissionsUpdated = 'role.permissions_updated';

    case SettingsUpdated = 'settings.updated';
    case SettingsLogoUpdated = 'settings.logo_updated';
    case SettingsLogoDeleted = 'settings.logo_deleted';
    case MailSettingsUpdated = 'settings.mail_updated';
    case MailTestSent = 'settings.mail_test_sent';
    case MailTestFailed = 'settings.mail_test_failed';

    case LeadCreated = 'lead.created';
    case LeadUpdated = 'lead.updated';
    case LeadAssigned = 'lead.assigned';
    case LeadStatusChanged = 'lead.status_changed';
    case LeadPriorityChanged = 'lead.priority_changed';
    case LeadQualificationChanged = 'lead.qualification_changed';
    case LeadNoteCreated = 'lead.note_created';
    case LeadNoteUpdated = 'lead.note_updated';
    case LeadContactRecorded = 'lead.contact_recorded';
    case LeadArchived = 'lead.archived';
    case LeadRestored = 'lead.restored';
    case LeadDuplicateOverride = 'lead.duplicate_override';
    case LeadBulkOperation = 'lead.bulk_operation';
    case LeadImported = 'lead.imported';
    case LeadExported = 'lead.exported';
    case LeadSourceUpdated = 'lead_source.updated';
    case LeadStatusConfigUpdated = 'lead_status.updated';
    case LeadInterestUpdated = 'lead_interest.updated';
}
