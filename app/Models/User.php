<?php

namespace App\Models;

use App\Support\Access\Enums\AccountPlan;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable([
    'name',
    'email',
    'password',
    'account_type',
    'telegram_id',
    'is_blocked',
])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Account types.
     */
    public const ACCOUNT_TYPE_USER = 'user';

    public const ACCOUNT_TYPE_ADMIN = 'admin';

    public const ACCOUNT_TYPE_MODERATOR = 'moderator';

    public const SUBSCRIPTION_PLAN_FREE = AccountPlan::Free->value;

    public const SUBSCRIPTION_PLAN_PLUS = AccountPlan::Plus->value;

    public const SUBSCRIPTION_PLAN_PRO = AccountPlan::Pro->value;

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_blocked' => 'boolean',
        ];
    }

    /**
     * Check if user is an admin.
     */
    public function isAdmin(): bool
    {
        return $this->account_type === self::ACCOUNT_TYPE_ADMIN;
    }

    /**
     * Check if user is a moderator.
     */
    public function isModerator(): bool
    {
        return $this->account_type === self::ACCOUNT_TYPE_MODERATOR;
    }

    /**
     * Check if account is blocked.
     */
    public function isBlocked(): bool
    {
        return (bool) $this->is_blocked;
    }

    /** @return HasMany<RequestLog, $this> */
    public function requestLogs(): HasMany
    {
        return $this->hasMany(RequestLog::class);
    }

    /** @return HasMany<UserSavedQuery, $this> */
    public function savedQueries(): HasMany
    {
        return $this->hasMany(UserSavedQuery::class);
    }

    /** @return HasMany<UserModulePin, $this> */
    public function modulePins(): HasMany
    {
        return $this->hasMany(UserModulePin::class);
    }

    /** @return HasMany<UserSubscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    /** @return HasMany<FeatureUsageDaily, $this> */
    public function featureUsageDaily(): HasMany
    {
        return $this->hasMany(FeatureUsageDaily::class);
    }

    /** @return HasOne<UserSubscription, $this> */
    public function activeSubscription(): HasOne
    {
        $now = now();

        return $this->hasOne(UserSubscription::class)->ofMany(
            ['ends_at' => 'max', 'id' => 'max'],
            static fn (Builder $query): Builder => $query
                ->where('status', UserSubscription::STATUS_ACTIVE)
                ->where('starts_at', '<=', $now)
                ->where('ends_at', '>', $now),
        );
    }

    public function currentPlan(): AccountPlan
    {
        $subscription = $this->relationLoaded('activeSubscription')
            ? $this->activeSubscription
            : $this->activeSubscription()->first();

        return AccountPlan::fromNullable($subscription?->plan);
    }

    /**
     * Scope a query to only include admin users.
     */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('account_type', self::ACCOUNT_TYPE_ADMIN);
    }

    /**
     * Scope a query to only include blocked users.
     */
    public function scopeBlocked(Builder $query): Builder
    {
        return $query->where('is_blocked', true);
    }
}
