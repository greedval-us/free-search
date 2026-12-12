<?php

namespace App\Services\Access;

use App\Exceptions\FeatureAccessDeniedException;
use App\Models\User;
use App\Services\Access\Contracts\FeatureAccessServiceInterface;
use App\Services\Access\DTO\FeatureAccessDecision;

final readonly class SiteIntelReportAccess
{
    private const RESOURCES = [
        'analytics' => 'site-intel.analytics',
        'seo-audit' => 'site-intel.seo-audit',
    ];

    public function __construct(private FeatureAccessServiceInterface $featureAccess) {}

    /** @return list<string> */
    public function availableTypes(User $user): array
    {
        return $this->resolveTypes($user, requireAny: false);
    }

    public function allows(User $user, string $type): bool
    {
        return $this->decision($user, $type)->allowed;
    }

    public function ensure(User $user, string $type): void
    {
        $decision = $this->decision($user, $type);
        if (! $decision->allowed) {
            throw new FeatureAccessDeniedException($decision);
        }
    }

    /** @return non-empty-list<string> */
    public function assertAny(User $user): array
    {
        $user->loadMissing('activeSubscription');

        return $this->resolveTypes($user, requireAny: true);
    }

    /** @return ($requireAny is true ? non-empty-list<string> : list<string>) */
    private function resolveTypes(User $user, bool $requireAny): array
    {
        $available = [];
        $firstDenial = null;

        foreach (array_keys(self::RESOURCES) as $type) {
            $decision = $this->decision($user, $type);
            if ($decision->allowed) {
                $available[] = $type;
            } else {
                $firstDenial ??= $decision;
            }
        }

        if ($requireAny && $available === []) {
            throw new FeatureAccessDeniedException($firstDenial);
        }

        return $available;
    }

    private function decision(User $user, string $type): FeatureAccessDecision
    {
        $resource = self::RESOURCES[$type] ?? null;
        if ($resource === null) {
            return new FeatureAccessDecision(
                allowed: false,
                feature: 'site-intel.reports',
                plan: $user->currentPlan()->value,
                limit: 0,
                used: 0,
                counts: false,
            );
        }

        return $this->featureAccess->inspect($user, $resource, false);
    }
}
