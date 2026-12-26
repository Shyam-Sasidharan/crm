<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\SendUserInvitationAction;
use App\Enums\AuditAction;
use App\Enums\EmailDeliveryStatus;
use App\Enums\UserStatus;
use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Requests\User\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\WelcomeNotification;
use App\Services\AdminSafetyGuard;
use App\Services\AuditLogger;
use App\Services\Mail\AccountMailer;
use App\Services\Mail\MailSettings;
use App\Services\OrganizationContext;
use App\Services\RoleAuthorizationService;
use App\Support\ApiResponse;
use App\Support\PermissionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class UserController extends Controller
{
    public function __construct(
        private readonly OrganizationContext $orgContext,
        private readonly RoleAuthorizationService $roleAuth,
        private readonly AdminSafetyGuard $safetyGuard,
        private readonly SendUserInvitationAction $sendInvitation,
        private readonly AuditLogger $auditLogger,
        private readonly AccountMailer $mailer,
        private readonly MailSettings $mailSettings,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $query = User::query()->with($this->relations());

        if (! $this->orgContext->isPlatformScope() && $this->orgContext->id() !== null) {
            $query->where('organization_id', $this->orgContext->id());
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like]);
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($role = $request->query('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        $allowedSorts = ['name', 'email', 'status', 'last_login_at', 'created_at'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? $request->query('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->query('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 5), 100);
        $paginator = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return ApiResponse::paginated(
            $paginator,
            UserResource::collection($paginator->items())->resolve(),
            'Users retrieved successfully.',
        );
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $sendInvitation = $request->boolean('send_invitation', true);

        $targetOrgId = $this->resolveTargetOrganizationId($actor, $data['organization_id'] ?? null, $data['roles']);

        $roles = $this->roleAuth->resolveAssignableRoles($actor, $data['roles'], $targetOrgId);

        abort_unless($actor->can('users.assign_roles'), 403);
        abort_if($targetOrgId === null && ! $roles->contains('name', PermissionRegistry::SUPER_ADMIN_ROLE), 422, 'Organization users must belong to an organization.');

        $user = DB::transaction(function () use ($data, $targetOrgId, $roles, $sendInvitation, $actor, $request) {
            $initialStatus = $sendInvitation
                ? UserStatus::Pending->value
                : ($data['status'] ?? UserStatus::Active->value);

            $user = User::query()->create([
                'organization_id' => $targetOrgId,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $sendInvitation ? Str::random(40) : $data['password'],
                'status' => $initialStatus,
                // Only the person can prove that they own the address.
                'email_verified_at' => null,
            ]);

            $user->syncRoles($roles);
            $user->load(['organization', 'roles']);

            $this->auditLogger->log(
                action: AuditAction::UserCreated,
                actor: $actor,
                subject: $user,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'organization_id' => $user->organization_id,
                    'status' => $user->status->value,
                    'roles' => $roles->pluck('name')->values()->all(),
                    'send_invitation' => $sendInvitation,
                ],
                organizationId: $user->organization_id,
                request: $request,
            );

            return $user;
        });

        // Sent after the account is saved, so a mail problem never loses the new user.
        $delivery = $sendInvitation
            ? $this->sendInvitation->execute($user, $actor)
            : $this->mailer->send($user, new WelcomeNotification($user->organization?->name ?? (string) config('crm.default_organization_name')));

        return ApiResponse::created(
            $this->present($user, $delivery),
            $sendInvitation
                ? $this->outcome($delivery, 'User created and invitation email sent.', 'User created, but the invitation email was not sent.')
                : $this->outcome($delivery, 'User created and welcome email sent.', 'User created, but the welcome email was not sent.'),
        );
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        $user->load($this->relations());

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'User retrieved successfully.',
        );
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $oldSnapshot = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'organization_id' => $user->organization_id,
            'status' => $user->status->value,
            'roles' => $user->roles()->pluck('name')->values()->all(),
        ];

        $newOrgId = $user->organization_id;
        if (array_key_exists('organization_id', $data)) {
            if (! $actor->isSuperAdmin() && $data['organization_id'] !== $actor->organization_id) {
                throw new AccessDeniedHttpException('You cannot move a user to another organization.');
            }
            $newOrgId = $data['organization_id'];
        }

        if (isset($data['status']) && $data['status'] !== $user->status->value) {
            Gate::authorize('updateStatus', $user);
            $this->ensureStatusAllowed($user, $data['status']);
            if ($data['status'] !== UserStatus::Active->value) {
                $this->safetyGuard->ensureCanDeactivate($user, $actor);
            }
        }

        if ($newOrgId !== $user->organization_id) {
            $this->safetyGuard->ensureCanDeactivate($user, $actor);
            // Existing organization roles cannot travel with a transferred user.
            if (! array_key_exists('roles', $data)) {
                return ApiResponse::error('Choose roles for the destination organization.', 422);
            }
        }

        $rolesToSync = null;
        if (array_key_exists('roles', $data)) {
            Gate::authorize('assignRoles', $user);
            $rolesToSync = $this->roleAuth->resolveAssignableRoles($actor, $data['roles'], $newOrgId);
            $this->safetyGuard->ensureCanChangeRoles($user, $rolesToSync->pluck('name')->all());
        }

        $effectiveRoles = $rolesToSync ?? $user->roles;
        abort_if($newOrgId === null && ! $effectiveRoles->contains('name', PermissionRegistry::SUPER_ADMIN_ROLE), 422, 'Organization users must belong to an organization.');

        $emailChanged = isset($data['email']) && $data['email'] !== $user->email;

        DB::transaction(function () use ($user, $data, $newOrgId, $rolesToSync, $oldSnapshot, $actor, $request, $emailChanged) {
            $fields = array_intersect_key($data, array_flip(['name', 'email', 'phone', 'status']));
            $fields['organization_id'] = $newOrgId;

            if ($emailChanged) {
                // Links sent to the old address must stop working, and the new address is not proven yet.
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                $fields['email_verified_at'] = null;
            }
            if ($emailChanged || ($data['status'] ?? null) === UserStatus::Inactive->value) {
                $fields += ['invitation_token_hash' => null, 'invitation_expires_at' => null];
            }

            $user->fill($fields)->save();

            if ($rolesToSync !== null) {
                $user->syncRoles($rolesToSync);

                $this->auditLogger->log(
                    action: AuditAction::UserRoleChanged,
                    actor: $actor,
                    subject: $user,
                    oldValues: ['roles' => $oldSnapshot['roles']],
                    newValues: ['roles' => $rolesToSync->pluck('name')->values()->all()],
                    organizationId: $user->organization_id,
                    request: $request,
                );
            }

            $user->load(['organization', 'roles']);

            $this->auditLogger->log(
                action: AuditAction::UserUpdated,
                actor: $actor,
                subject: $user,
                oldValues: $oldSnapshot,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'organization_id' => $user->organization_id,
                    'status' => $user->status->value,
                    'roles' => $user->roles->pluck('name')->values()->all(),
                ],
                organizationId: $user->organization_id,
                request: $request,
            );
        });

        if ($emailChanged && $user->status !== UserStatus::Inactive) {
            $delivery = $user->status === UserStatus::Pending
                ? $this->sendInvitation->execute($user, $actor)
                : $this->sendVerification($user, $actor, $request);

            return ApiResponse::success(
                $this->present($user, $delivery),
                $this->outcome($delivery, 'User updated. An email was sent to the new address.', 'User updated, but the email to the new address was not sent.'),
            );
        }

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'User updated successfully.',
        );
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): JsonResponse
    {
        Gate::authorize('updateStatus', $user);

        /** @var User $actor */
        $actor = $request->user();
        $newStatus = $request->validated('status');
        $oldStatus = $user->status->value;

        if ($newStatus !== $oldStatus) {
            $this->ensureStatusAllowed($user, $newStatus);
        }
        if ($newStatus !== UserStatus::Active->value && $newStatus !== $oldStatus) {
            $this->safetyGuard->ensureCanDeactivate($user, $actor);
        }

        $user->forceFill([
            'status' => $newStatus,
            // An outstanding invitation must not outlive a deactivation.
            'invitation_token_hash' => null,
            'invitation_expires_at' => null,
        ])->save();
        $user->load(['organization', 'roles']);

        $this->auditLogger->log(
            action: AuditAction::UserStatusChanged,
            actor: $actor,
            subject: $user,
            oldValues: ['status' => $oldStatus],
            newValues: ['status' => $newStatus],
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'User status updated successfully.',
        );
    }

    public function resendInvitation(Request $request, User $user): JsonResponse
    {
        Gate::authorize('resendInvitation', $user);

        if (! $user->awaitingSetup()) {
            return ApiResponse::error('This account is already set up, so it does not need an invitation.', 409);
        }
        if ($user->status === UserStatus::Inactive) {
            Gate::authorize('updateStatus', $user);
            $user->forceFill(['status' => UserStatus::Pending->value])->save();
        }

        $delivery = $this->sendInvitation->execute($user, $request->user());

        return ApiResponse::success(
            $this->present($user, $delivery),
            $this->outcome($delivery, 'Invitation email sent. Earlier links no longer work.', 'The invitation email was not sent.'),
        );
    }

    public function revokeInvitation(Request $request, User $user): JsonResponse
    {
        Gate::authorize('resendInvitation', $user);

        if (! $user->awaitingSetup() || $user->invitation_token_hash === null) {
            return ApiResponse::error('This user has no outstanding invitation.', 409);
        }

        $user->forceFill(['invitation_token_hash' => null, 'invitation_expires_at' => null])->save();
        $this->auditLogger->log(
            action: AuditAction::UserInvitationRevoked,
            actor: $request->user(),
            subject: $user,
            newValues: ['email' => $user->email],
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            (new UserResource($user->load($this->relations())))->resolve(),
            'Invitation revoked. The link no longer works.',
        );
    }

    public function resendVerification(Request $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        if (! $user->isActive() || $user->hasVerifiedEmail()) {
            return ApiResponse::error('Only active accounts with an unconfirmed email address can receive this email.', 409);
        }

        $delivery = $this->sendVerification($user, $request->user(), $request);

        return ApiResponse::success(
            $this->present($user, $delivery),
            $this->outcome($delivery, 'Verification email sent.', 'The verification email was not sent.'),
        );
    }

    /** Accounts become active only through the invitation, and pending only by sending one. */
    private function ensureStatusAllowed(User $user, string $status): void
    {
        if ($status === UserStatus::Pending->value) {
            throw new ConflictException('An account becomes pending only when an invitation is sent.');
        }
        if ($status === UserStatus::Active->value && $user->awaitingSetup()) {
            throw new ConflictException('This person has not set up the account yet. Send the invitation again; the account becomes active when they accept it.');
        }
    }

    private function sendVerification(User $user, ?User $actor, Request $request): EmailDelivery
    {
        $delivery = $this->mailer->send($user, new VerifyEmailNotification());
        $accepted = $delivery->status === EmailDeliveryStatus::Accepted;
        $this->auditLogger->log(
            action: $accepted ? AuditAction::UserVerificationSent : AuditAction::UserVerificationFailed,
            actor: $actor,
            subject: $user,
            newValues: ['email' => $user->email] + ($accepted ? [] : ['reason' => $delivery->error]),
            organizationId: $user->organization_id,
            request: $request,
        );

        return $delivery;
    }

    /** @return list<string> */
    private function relations(): array
    {
        return $this->mailSettings->ready() ? ['organization', 'roles', 'latestEmail'] : ['organization', 'roles'];
    }

    /** @return array<string, mixed> */
    private function present(User $user, EmailDelivery $delivery): array
    {
        $user->load(['organization', 'roles'])->setRelation('latestEmail', $delivery);

        return (new UserResource($user))->resolve();
    }

    private function outcome(EmailDelivery $delivery, string $sent, string $notSent): string
    {
        return $delivery->status === EmailDeliveryStatus::Accepted ? $sent : "{$notSent} {$delivery->error}";
    }

    /**
     * @param  list<string>  $roleNames
     */
    private function resolveTargetOrganizationId(User $actor, ?int $requestedOrgId, array $roleNames): ?int
    {
        if (! $actor->isSuperAdmin()) {
            if ($requestedOrgId !== null && $requestedOrgId !== $actor->organization_id) {
                throw new AccessDeniedHttpException('You cannot create users in another organization.');
            }

            return $actor->organization_id;
        }

        if ($requestedOrgId !== null) {
            return $requestedOrgId;
        }

        if (in_array(PermissionRegistry::SUPER_ADMIN_ROLE, $roleNames, true)) {
            return null;
        }

        return $this->orgContext->id() ?? $actor->organization_id;
    }
}
