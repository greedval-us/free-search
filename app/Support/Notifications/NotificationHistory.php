<?php

namespace App\Support\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class NotificationHistory
{
    public function hasFingerprint(User $user, string $fingerprint, int $hours): bool
    {
        return $user->notifications()
            ->reorder()
            ->where('created_at', '>=', now()->subHours($hours))
            ->where('data->fingerprint', $fingerprint)
            ->exists();
    }

    public function hasLoginIp(User $user, string $ip): bool
    {
        return $user->notifications()
            ->reorder()
            ->where('created_at', '>=', now()->subHours(config('notifications.history_hours.login_ip')))
            ->where('data->kind', 'security')
            ->where('data->meta->ip', $ip)
            ->where(static function (Builder $query): void {
                // Older login notifications only recorded the event in the fingerprint.
                $query->where('data->meta->event', 'login')
                    ->orWhere('data->fingerprint', 'like', 'login:%')
                    ->orWhere('data->fingerprint', 'like', 'login-new-ip:%');
            })
            ->exists();
    }
}
