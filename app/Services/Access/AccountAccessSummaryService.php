<?php

namespace App\Services\Access;

use App\Models\FeatureUsageDaily;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Access\Contracts\AccessPolicyResolverInterface;
use App\Services\Access\Contracts\PlanQuotaResolverInterface;
use App\Support\Access\Enums\AccountPlan;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class AccountAccessSummaryService
{
    public function __construct(
        private readonly AccessPolicyResolverInterface $policies,
        private readonly PlanQuotaResolverInterface $quotas,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forRequest(Request $request): array
    {
        // Billing exposes this snapshot both as a page prop and in shared auth props.
        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, $this->forUser($request->user()));
        }

        return $request->attributes->get(self::class);
    }

    /** @return array<string, mixed> */
    public function forUser(?User $user): array
    {
        if ($user === null) {
            return [
                'plan' => AccountPlan::Free->value,
                'subscription' => null,
                'features' => $this->featureSummaries(AccountPlan::Free, []),
            ];
        }

        $subscription = $user->relationLoaded('activeSubscription')
            ? $user->activeSubscription
            : $user->activeSubscription()->first();
        $plan = AccountPlan::fromNullable($subscription?->plan);
        $unlimited = $this->policies->canBypass($user);
        $usage = $unlimited ? [] : $this->usageForToday($user);

        return [
            'plan' => $plan->value,
            'subscription' => $subscription instanceof UserSubscription ? [
                'plan' => $subscription->plan,
                'status' => $subscription->status,
                'starts_at' => $subscription->starts_at->toISOString(),
                'ends_at' => $subscription->ends_at->toISOString(),
            ] : null,
            'features' => $this->featureSummaries($plan, $usage, $unlimited),
        ];
    }

    /**
     * @param  array<string, int>  $usage
     * @return array<string, array{limit: int, used: int, remaining: int, allowed: bool, unlimited: bool}>
     */
    private function featureSummaries(AccountPlan $plan, array $usage, bool $unlimited = false): array
    {
        $result = [];

        foreach ($this->summaryFeatures() as $feature) {
            $policy = $this->policies->resourcePolicy($feature);
            $limit = $this->quotas->limitFor($plan, $policy);
            $used = max(0, (int) ($usage[$policy->quotaKey] ?? 0));

            $result[$feature] = [
                'limit' => $limit,
                'used' => $used,
                'remaining' => max(0, $limit - $used),
                'allowed' => $unlimited || $used < $limit,
                'unlimited' => $unlimited,
            ];
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function summaryFeatures(): array
    {
        $features = ['analytics', 'parser'];

        $resources = config('access.resources', []);
        if (! is_array($resources)) {
            return $features;
        }

        foreach ($resources as $resource => $config) {
            if (! is_array($config)) {
                continue;
            }

            $features[] = (string) $resource;
        }

        return $features;
    }

    /**
     * @return array<string, int>
     */
    private function usageForToday(User $user): array
    {
        if ($user->relationLoaded('featureUsageDaily')) {
            return $user->featureUsageDaily
                ->pluck('used', 'feature')
                ->map(static fn (mixed $value): int => (int) $value)
                ->toArray();
        }

        return FeatureUsageDaily::query()
            ->where('user_id', $user->id)
            ->where('usage_date', CarbonImmutable::now(config('app.timezone'))->startOfDay())
            ->pluck('used', 'feature')
            ->map(static fn (mixed $value): int => (int) $value)
            ->toArray();
    }
}
