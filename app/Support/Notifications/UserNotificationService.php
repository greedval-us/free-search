<?php

namespace App\Support\Notifications;

use App\Models\User;
use App\Models\UserSubscription;
use App\Notifications\SystemDatabaseNotification;
use Carbon\CarbonInterface;

final class UserNotificationService
{
    public function __construct(private readonly NotificationHistory $history) {}

    public function sendWelcome(User $user): void
    {
        $this->sendUniqueWithinWindow(
            user: $user,
            fingerprint: 'welcome',
            payload: [
                'title_key' => 'systemNotifications.welcome.title',
                'body_key' => 'systemNotifications.welcome.body',
                'url' => route('dashboard', absolute: false),
                'kind' => 'welcome',
            ],
            hours: config('notifications.history_hours.welcome'),
        );
    }

    public function sendLoginNotifications(
        User $user,
        string $ip,
        string $userAgent,
        CarbonInterface $occurredAt,
    ): void {
        $isNewIp = ! $this->history->hasLoginIp($user, $ip);

        $this->sendLoginGreeting($user, $ip, $userAgent, $occurredAt);

        if ($isNewIp) {
            $this->sendNewIpLoginAlert($user, $ip, $userAgent, $occurredAt);
        }
    }

    private function sendLoginGreeting(
        User $user,
        string $ip,
        string $userAgent,
        CarbonInterface $occurredAt,
    ): void {
        $this->sendUniqueWithinWindow(
            user: $user,
            fingerprint: 'login:'.$occurredAt->format('Y-m-d'),
            payload: [
                'title_key' => 'systemNotifications.loginGreeting.title',
                'body_key' => 'systemNotifications.loginGreeting.body',
                'body_params' => [
                    'date' => $occurredAt->format('d.m.Y H:i'),
                    'ip' => $ip,
                ],
                'url' => route('dashboard', absolute: false),
                'kind' => 'security',
                'meta' => [
                    'event' => 'login',
                    'ip' => $ip,
                    'user_agent' => $userAgent,
                    'occurred_at' => $occurredAt->toIso8601String(),
                ],
            ],
            hours: config('notifications.history_hours.login_greeting'),
        );
    }

    private function sendNewIpLoginAlert(
        User $user,
        string $ip,
        string $userAgent,
        CarbonInterface $occurredAt,
    ): void {
        $this->sendUniqueWithinWindow(
            user: $user,
            fingerprint: 'login-new-ip:'.$ip,
            payload: [
                'title_key' => 'systemNotifications.newIpLogin.title',
                'body_key' => 'systemNotifications.newIpLogin.body',
                'body_params' => [
                    'ip' => $ip,
                    'date' => $occurredAt->format('d.m.Y H:i'),
                ],
                'url' => route('security.edit', absolute: false),
                'kind' => 'security',
                'meta' => [
                    'event' => 'login',
                    'ip' => $ip,
                    'user_agent' => $userAgent,
                    'occurred_at' => $occurredAt->toIso8601String(),
                ],
            ],
            hours: config('notifications.history_hours.login_ip'),
        );
    }

    public function sendSubscriptionActivated(
        User $user,
        UserSubscription $subscription,
        bool $renewed = false,
    ): void {
        $plan = strtoupper((string) $subscription->plan);
        $endsAt = $subscription->ends_at;

        if ($endsAt === null) {
            return;
        }

        $this->sendUniqueWithinWindow(
            user: $user,
            fingerprint: sprintf(
                'subscription-%s:%s:%s',
                $renewed ? 'renewed' : 'activated',
                $subscription->getKey(),
                $endsAt->toDateString(),
            ),
            payload: [
                'title_key' => $renewed
                    ? 'systemNotifications.subscriptionRenewed.title'
                    : 'systemNotifications.subscriptionActivated.title',
                'body_key' => $renewed
                    ? 'systemNotifications.subscriptionRenewed.body'
                    : 'systemNotifications.subscriptionActivated.body',
                'body_params' => [
                    'plan' => $plan,
                    'date' => $endsAt->format('d.m.Y H:i'),
                ],
                'url' => route('billing.edit', absolute: false),
                'kind' => 'billing',
                'meta' => [
                    'subscription_id' => $subscription->getKey(),
                    'plan' => $subscription->plan,
                    'ends_at' => $endsAt->toIso8601String(),
                    'renewed' => $renewed,
                ],
            ],
            hours: config('notifications.history_hours.subscription_activated'),
        );
    }

    public function sendPasswordChanged(
        User $user,
        string $source,
        ?string $ip = null,
    ): void {
        $this->sendUniqueWithinWindow(
            user: $user,
            fingerprint: 'password-changed:'.$source.':'.now()->format('Y-m-d-H'),
            payload: [
                'title_key' => $source === 'password_reset'
                    ? 'systemNotifications.passwordReset.title'
                    : 'systemNotifications.passwordChanged.title',
                'body_key' => $source === 'password_reset'
                    ? 'systemNotifications.passwordReset.body'
                    : 'systemNotifications.passwordChanged.body',
                'body_params' => [
                    'ipSuffix' => $ip !== null ? " (IP: {$ip})" : '',
                ],
                'url' => route('security.edit', absolute: false),
                'kind' => 'security',
                'meta' => [
                    'source' => $source,
                    'ip' => $ip,
                    'changed_at' => now()->toIso8601String(),
                ],
            ],
            hours: config('notifications.history_hours.password_changed'),
        );
    }

    public function sendTelegramBotLinked(User $user, string $telegramId): void
    {
        $this->sendTelegramBotLinkChanged($user, $telegramId, linked: true);
    }

    public function sendTelegramBotUnlinked(User $user, string $telegramId): void
    {
        $this->sendTelegramBotLinkChanged($user, $telegramId, linked: false);
    }

    private function sendTelegramBotLinkChanged(User $user, string $telegramId, bool $linked): void
    {
        $key = $linked ? 'telegramBotLinked' : 'telegramBotUnlinked';

        // Each completed change matters, including relinking within the same hour.
        $user->notify(new SystemDatabaseNotification([
            'title_key' => 'systemNotifications.'.$key.'.title',
            'body_key' => 'systemNotifications.'.$key.'.body',
            'body_params' => ['telegramId' => $telegramId],
            'url' => route('telegram-bot.settings', absolute: false),
            'kind' => 'security',
            'meta' => [
                'event' => $linked ? 'telegram_bot_linked' : 'telegram_bot_unlinked',
                'telegram_id' => $telegramId,
                'changed_at' => now()->toIso8601String(),
            ],
        ]));
    }

    public function sendSubscriptionExpiringTomorrow(
        User $user,
        UserSubscription $subscription,
    ): void {
        $plan = strtoupper((string) $subscription->plan);
        $endsAt = $subscription->ends_at;

        if ($endsAt === null) {
            return;
        }

        $this->sendUniqueWithinWindow(
            user: $user,
            fingerprint: 'subscription-expiring:'.$subscription->getKey().':'.$endsAt->toDateString(),
            payload: [
                'title_key' => 'systemNotifications.subscriptionExpiringTomorrow.title',
                'body_key' => 'systemNotifications.subscriptionExpiringTomorrow.body',
                'body_params' => [
                    'plan' => $plan,
                    'date' => $endsAt->format('d.m.Y H:i'),
                ],
                'url' => route('billing.edit', absolute: false),
                'kind' => 'billing',
                'meta' => [
                    'subscription_id' => $subscription->getKey(),
                    'plan' => $subscription->plan,
                    'ends_at' => $endsAt->toIso8601String(),
                ],
            ],
            hours: config('notifications.history_hours.subscription_expiring'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendUniqueWithinWindow(
        User $user,
        string $fingerprint,
        array $payload,
        int $hours,
    ): void {
        if ($this->history->hasFingerprint($user, $fingerprint, $hours)) {
            return;
        }

        $user->notify(new SystemDatabaseNotification([
            ...$payload,
            'fingerprint' => $fingerprint,
        ]));
    }
}
