<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('audit_logs.view');
    }

    public function view(User $user, AuditLog $auditLog): bool
    {
        if (! $user->can('audit_logs.view')) {
            return false;
        }

        return $user->isSuperAdmin()
            || ($user->organization_id !== null && $auditLog->organization_id === $user->organization_id);
    }
}
