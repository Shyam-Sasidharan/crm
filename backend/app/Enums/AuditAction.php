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
}
