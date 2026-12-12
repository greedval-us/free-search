<?php

namespace App\Modules\SiteIntel\Application\Services\SiteIntelAnalytics;

final class SiteIntelAnalyticsScoreCalculator
{
    private const HEALTH_ACTIONS = [
        'enforce_https' => ['final_url_not_https'],
        'renew_ssl_certificate' => ['ssl_expired', 'ssl_expiring_soon'],
    ];

    private const DOMAIN_ACTIONS = [
        'configure_email_security' => ['missing_spf', 'missing_dmarc'],
        'review_dns_configuration' => ['no_ns_records', 'no_a_or_aaaa_records'],
        'renew_domain_early' => ['domain_expired', 'domain_expires_soon', 'domain_expires_in_90_days'],
        'check_whois_visibility' => ['whois_unavailable'],
    ];

    /**
     * @param  array<string, mixed>  $siteHealth
     * @param  array<string, mixed>  $domainLite
     * @return array{healthScore: int, domainRiskScore: int, overallScore: int}
     */
    public function calculate(array $siteHealth, array $domainLite): array
    {
        $healthScore = (int) ($siteHealth['score']['value'] ?? 0);
        $domainRiskScore = (int) ($domainLite['risk']['score'] ?? 0);

        return [
            'healthScore' => $healthScore,
            'domainRiskScore' => $domainRiskScore,
            'overallScore' => $this->overall($healthScore, $domainRiskScore),
        ];
    }

    /** @return array<string, int> Score change for each action considered in isolation. */
    public function impact(array $siteHealth, array $domainLite, array $recommendations): array
    {
        $scores = $this->calculate($siteHealth, $domainLite);
        $health = $siteHealth['score']['breakdown'] ?? [];
        $domain = $domainLite['risk']['breakdown'] ?? [];
        $impact = [];

        foreach ($recommendations as $action) {
            $headers = $action === 'improve_security_headers';
            if ($health !== [] && ($headers || isset(self::HEALTH_ACTIONS[$action]))) {
                $keys = $headers
                    ? array_filter(array_column($health, 'key'), static fn (string $key) => str_starts_with($key, 'missing_'))
                    : self::HEALTH_ACTIONS[$action];
                $remaining = $this->remainingPenalty($health, $keys);
                $newScore = $this->overall(100 - $remaining, $scores['domainRiskScore']);
            } elseif ($domain !== [] && isset(self::DOMAIN_ACTIONS[$action])) {
                $remaining = $this->remainingPenalty($domain, self::DOMAIN_ACTIONS[$action]);
                $newScore = $this->overall($scores['healthScore'], $remaining);
            } else {
                continue;
            }

            if ($newScore > $scores['overallScore']) {
                $impact[$action] = $newScore - $scores['overallScore'];
            }
        }

        return $impact;
    }

    private function remainingPenalty(array $breakdown, array $removed): int
    {
        $remaining = 0;
        foreach ($breakdown as $item) {
            if (! in_array($item['key'], $removed, true)) {
                $remaining += $item['points'];
            }
        }

        return min(100, $remaining);
    }

    private function overall(int $health, int $domainRisk): int
    {
        return (int) round(($health + (100 - $domainRisk)) / 2);
    }
}
