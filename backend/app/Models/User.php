<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\Mail\AccountMailer;
use App\Support\PermissionRegistry;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected string $guard_name = 'web';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'name',
        'email',
        'phone',
        'password',
        'avatar_path',
        'status',
        'invitation_token_hash',
        'invitation_sent_at',
        'invitation_expires_at',
        'email_verified_at',
        'last_login_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'invitation_token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'invitation_sent_at' => 'datetime',
            'invitation_expires_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', UserStatus::Active->value);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(PermissionRegistry::SUPER_ADMIN_ROLE);
    }

    public function isOrgAdmin(): bool
    {
        return $this->hasRole(PermissionRegistry::ORG_ADMIN_ROLE);
    }

    /**
     * @return HasOne<EmailDelivery, $this>
     */
    public function latestEmail(): HasOne
    {
        return $this->hasOne(EmailDelivery::class)->latestOfMany();
    }

    /** True until an invited person has chosen a password. Such an account must never be switched on by hand. */
    public function awaitingSetup(): bool
    {
        return $this->status === UserStatus::Pending
            || ($this->status === UserStatus::Inactive
                && $this->invitation_sent_at !== null
                && $this->email_verified_at === null
                && $this->last_login_at === null);
    }

    /** @return 'sent'|'expired'|'revoked'|'not_sent'|null  Null when the account is already set up. */
    public function invitationStatus(): ?string
    {
        return match (true) {
            ! $this->awaitingSetup() => null,
            $this->invitation_token_hash !== null => $this->invitation_expires_at?->isFuture() ? 'sent' : 'expired',
            $this->invitation_sent_at !== null => 'revoked',
            default => 'not_sent',
        };
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return Storage::disk(config('crm.uploads.disk', 'public'))->url($this->avatar_path);
    }

    public function sendPasswordResetNotification($token): void
    {
        app(AccountMailer::class)->send($this, new ResetPasswordNotification($token));
    }

    public function sendEmailVerificationNotification(): void
    {
        app(AccountMailer::class)->send($this, new VerifyEmailNotification());
    }
}
