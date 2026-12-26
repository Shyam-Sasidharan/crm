<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Enums\EmailDeliveryStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\AccountActivatedNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\AuditLogger;
use App\Services\Mail\AccountMailer;
use App\Services\SettingsService;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SettingsService $settingsService,
        private readonly AccountMailer $mailer,
    ) {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $email = mb_strtolower(trim($credentials['email']));
        $remember = (bool) ($credentials['remember'] ?? false);

        $user = User::query()
            ->with(['organization', 'roles.permissions'])
            ->where('email', $email)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $this->auditLogger->logFailedLogin($email, $request);

            return ApiResponse::error(
                'These credentials do not match our records.',
                Response::HTTP_UNAUTHORIZED,
            );
        }

        if (! $user->isActive()) {
            $message = $user->status === UserStatus::Pending
                ? 'Your account is pending activation. Please use your invitation link or contact your administrator.'
                : 'Your account is inactive. Please contact your administrator.';

            return ApiResponse::error($message, Response::HTTP_FORBIDDEN);
        }

        if ($user->organization && ! $user->organization->isActive() && ! $user->isSuperAdmin()) {
            return ApiResponse::error(
                'Your organization is currently inactive. Please contact your administrator.',
                Response::HTTP_FORBIDDEN,
            );
        }

        Auth::guard('web')->login($user, $remember);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $this->auditLogger->log(
            action: AuditAction::AuthLoginSucceeded,
            actor: $user,
            subject: $user,
            newValues: ['remember' => $remember],
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            $this->authPayload($user),
            'Logged in successfully.',
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $this->auditLogger->log(
                action: AuditAction::AuthLogout,
                actor: $user,
                subject: $user,
                organizationId: $user->organization_id,
                request: $request,
            );
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success(null, 'Logged out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['organization', 'roles.permissions']);

        return ApiResponse::success(
            $this->authPayload($user),
            'Authenticated user retrieved.',
        );
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $email = mb_strtolower(trim($request->validated('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user && $user->isActive()) {
            // Sent after the response, so its speed does not reveal whether the account exists.
            defer(fn () => Password::broker()->sendResetLink(['email' => $email]));

            $this->auditLogger->log(
                action: AuditAction::AuthPasswordResetRequested,
                actor: null,
                subject: $user,
                newValues: ['email' => $email],
                organizationId: $user->organization_id,
                request: $request,
            );
        }

        // Always return a generic message to avoid account enumeration.
        return ApiResponse::success(
            null,
            'If an active account exists for that email address, a password reset link has been sent.',
        );
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        $status = Password::broker()->reset(
            $credentials,
            function (User $user, string $password) use ($request) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $this->auditLogger->log(
                    action: AuditAction::AuthPasswordResetCompleted,
                    actor: $user,
                    subject: $user,
                    organizationId: $user->organization_id,
                    request: $request,
                );
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return ApiResponse::error(
                'The password reset link is invalid or has expired.',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ['token' => ['The password reset link is invalid or has expired.']],
            );
        }

        return ApiResponse::success(null, 'Your password has been reset successfully. You may now sign in.');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'password' => $request->validated('password'),
            'remember_token' => Str::random(60),
        ])->save();

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $this->auditLogger->log(
            action: AuditAction::AuthPasswordChanged,
            actor: $user,
            subject: $user,
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(null, 'Password changed successfully.');
    }

    public function sendVerificationNotification(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return ApiResponse::success(null, 'Your email address is already verified.');
        }

        $delivery = $this->mailer->send($user, new VerifyEmailNotification());

        return $delivery->status === EmailDeliveryStatus::Accepted
            ? ApiResponse::success(null, 'Verification link sent to your email address.')
            : ApiResponse::error('The verification email could not be sent. Please contact your administrator.', Response::HTTP_SERVICE_UNAVAILABLE);
    }

    public function verifyEmail(Request $request, string $id, string $hash): JsonResponse
    {
        if (! $request->hasValidSignature()) {
            return ApiResponse::error(
                'The email verification link is invalid or has expired.',
                Response::HTTP_FORBIDDEN,
            );
        }

        $user = User::query()->findOrFail($id);

        if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
            return ApiResponse::error('Invalid email verification hash.', Response::HTTP_FORBIDDEN);
        }

        if ($user->hasVerifiedEmail()) {
            return ApiResponse::success(null, 'Email address is already verified.');
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        $this->auditLogger->log(
            action: AuditAction::AuthEmailVerified,
            actor: $user,
            subject: $user,
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(null, 'Email address verified successfully.');
    }

    public function acceptInvitation(AcceptInvitationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $email = mb_strtolower(trim($data['email']));

        $invalid = 'The invitation link is invalid or has already been used or replaced. Please ask your administrator for a new invitation.';

        // The row stays locked while it is checked and used, so one link can never activate twice.
        [$user, $error] = DB::transaction(function () use ($email, $data, $request, $invalid): array {
            $user = User::query()->with('organization')->where('email', $email)->lockForUpdate()->first();

            if (! $user || $user->status !== UserStatus::Pending || ! $user->invitation_token_hash || ! $user->invitation_expires_at
                || ! hash_equals($user->invitation_token_hash, hash('sha256', $data['token']))) {
                return [null, $invalid];
            }
            if ($user->invitation_expires_at->isPast()) {
                return [null, 'The invitation link has expired. Please ask your administrator to resend the invitation.'];
            }
            if ($user->organization && ! $user->organization->isActive()) {
                return [null, 'Your organization is currently inactive. Please contact your administrator.'];
            }

            $user->forceFill([
                'password' => $data['password'],
                'status' => UserStatus::Active->value,
                'email_verified_at' => now(),
                'invitation_token_hash' => null,
                'invitation_expires_at' => null,
                'remember_token' => Str::random(60),
            ])->save();

            $this->auditLogger->log(
                action: AuditAction::AuthInvitationAccepted,
                actor: $user,
                subject: $user,
                organizationId: $user->organization_id,
                request: $request,
            );

            return [$user, null];
        });

        if ($error !== null) {
            return ApiResponse::error($error, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        defer(fn () => $this->mailer->send($user, new AccountActivatedNotification(
            $user->organization?->name ?? (string) config('crm.default_organization_name'),
        )));

        return ApiResponse::success(
            null,
            'Your account has been activated. You can now sign in.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function authPayload(User $user): array
    {
        $settings = $user->organization
            ? $this->settingsService->getForOrganization($user->organization)
            : null;

        return [
            'user' => (new UserResource($user, true))->resolve(),
            'settings' => $settings,
        ];
    }
}
