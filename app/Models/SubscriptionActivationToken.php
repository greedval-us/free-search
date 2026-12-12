<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionActivationToken extends Model
{
    private const VALID_FOR_DAYS = 30;

    public const DEFAULT_DURATION_DAYS = 30;

    protected $fillable = [
        'token',
        'plan',
        'note',
        'expires_at',
        'used_at',
        'used_by_user_id',
        'used_subscription_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'duration_days' => 'integer',
            'used_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $token): void {
            $value = $token->getAttribute('token');
            $token->token = is_string($value) && $value !== ''
                ? self::normalizeToken($value)
                : self::generateUniqueToken();
            $token->duration_days ??= self::DEFAULT_DURATION_DAYS;
            $token->expires_at ??= CarbonImmutable::now(config('app.timezone'))->addDays(self::VALID_FOR_DAYS);
        });

        static::updating(function (self $token): void {
            if ($token->isDirty('token')) {
                $token->token = self::normalizeToken((string) $token->token);
            }
        });
    }

    public static function normalizeToken(string $value): string
    {
        $normalized = strtoupper((string) preg_replace('/[^A-Z0-9]+/i', '', $value));

        return implode('-', str_split($normalized, 4));
    }

    /** @return BelongsTo<User, $this> */
    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by_user_id');
    }

    /** @return BelongsTo<UserSubscription, $this> */
    public function usedSubscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'used_subscription_id');
    }

    private static function generateUniqueToken(): string
    {
        do {
            $token = self::randomToken();
        } while (self::query()->where('token', $token)->exists());

        return $token;
    }

    private static function randomToken(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $segments = [];

        for ($segment = 0; $segment < 4; $segment++) {
            $value = '';

            for ($index = 0; $index < 4; $index++) {
                $value .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            $segments[] = $value;
        }

        return implode('-', $segments);
    }
}
