<?php

namespace App\Modules\SiteIntel\Application\Services\DomainLite;

use App\Modules\SiteIntel\Enums\SiteIntelScoreLevel;
use Carbon\Carbon;

final class DomainLiteRiskScoreCalculator
{
    private const SIGNAL_POINTS = [
        'no_a_or_aaaa_records' => 25,
        'no_ns_records' => 20,
        'no_mx_records' => 10,
        'missing_spf' => 8,
        'weak_spf_policy' => 12,
        'soft_spf_policy' => 4,
        'spf_too_many_includes' => 6,
        'missing_dmarc' => 8,
        'dmarc_monitoring_only' => 8,
        'dmarc_partial_enforcement' => 4,
        'dnssec_missing' => 4,
        'whois_unavailable' => 8,
        'new_domain_30_days' => 28,
        'new_domain_90_days' => 14,
        'domain_expired' => 40,
        'domain_expires_soon' => 20,
        'domain_expires_in_90_days' => 10,
    ];

    private const MAX_SPF_INCLUDES_BEFORE_WARNING = 5;

    private const FULL_DMARC_ENFORCEMENT_PERCENT = 100;

    private const HIGH_RISK_DOMAIN_AGE_DAYS = 30;

    private const MEDIUM_RISK_DOMAIN_AGE_DAYS = 90;

    private const EXPIRY_WARNING_DAYS = 30;

    private const EXPIRY_NOTICE_DAYS = 90;

    private const SCORE_MIN = 0;

    private const SCORE_MAX = 100;

    private const SCORE_HIGH_THRESHOLD = 60;

    private const SCORE_MEDIUM_THRESHOLD = 30;

    /**
     * @param  array<string, mixed>  $dns
     * @param  array<string, mixed>  $whois
     * @return array<string, mixed>
     */
    public function calculate(array $dns, array $whois): array
    {
        $signals = [...$this->dnsSignals($dns), ...$this->registrationSignals($whois)];
        $breakdown = array_map(
            static fn (string $key): array => ['key' => $key, 'points' => self::SIGNAL_POINTS[$key]],
            $signals,
        );
        $score = array_sum(array_column($breakdown, 'points'));
        $score = max(self::SCORE_MIN, min(self::SCORE_MAX, $score));
        $level = SiteIntelScoreLevel::fromThresholds(
            $score,
            self::SCORE_HIGH_THRESHOLD,
            self::SCORE_MEDIUM_THRESHOLD,
        )->value;

        return [
            'score' => $score,
            'level' => $level,
            'signals' => $signals,
            'breakdown' => $breakdown,
        ];
    }

    /** @return list<string> */
    private function dnsSignals(array $dns): array
    {
        $signals = [];
        if (empty($dns['a']) && empty($dns['aaaa'])) {
            $signals[] = 'no_a_or_aaaa_records';
        }

        if (empty($dns['ns'])) {
            $signals[] = 'no_ns_records';
        }

        if (empty($dns['mx'])) {
            $signals[] = 'no_mx_records';
        }

        if (($dns['emailSecurity']['hasSpf'] ?? false) !== true) {
            $signals[] = 'missing_spf';
        }

        $spfQualifier = $dns['emailSecurity']['spfPolicy']['allQualifier'] ?? null;
        if ($spfQualifier === '+' || $spfQualifier === '?') {
            $signals[] = 'weak_spf_policy';
        } elseif ($spfQualifier === '~') {
            $signals[] = 'soft_spf_policy';
        }

        $spfIncludeCount = (int) ($dns['emailSecurity']['spfPolicy']['includeCount'] ?? 0);
        if ($spfIncludeCount >= self::MAX_SPF_INCLUDES_BEFORE_WARNING) {
            $signals[] = 'spf_too_many_includes';
        }

        if (($dns['emailSecurity']['hasDmarc'] ?? false) !== true) {
            $signals[] = 'missing_dmarc';
        }

        $dmarcPolicy = $dns['emailSecurity']['dmarcPolicy']['policy'] ?? null;
        if ($dmarcPolicy === 'none') {
            $signals[] = 'dmarc_monitoring_only';
        }

        $dmarcPct = $dns['emailSecurity']['dmarcPolicy']['percentage'] ?? null;
        if (is_int($dmarcPct) && $dmarcPct > 0 && $dmarcPct < self::FULL_DMARC_ENFORCEMENT_PERCENT) {
            $signals[] = 'dmarc_partial_enforcement';
        }

        if (($dns['dnssec']['enabled'] ?? false) !== true) {
            $signals[] = 'dnssec_missing';
        }

        return $signals;
    }

    /** @return list<string> */
    private function registrationSignals(array $whois): array
    {
        $signals = [];
        if (($whois['available'] ?? false) !== true) {
            $signals[] = 'whois_unavailable';
        }

        if (is_string($whois['createdAt'] ?? null)) {
            $createdAt = Carbon::parse($whois['createdAt']);
            $domainAgeDays = $createdAt->diffInDays(Carbon::now(), false);

            if ($domainAgeDays >= 0 && $domainAgeDays <= self::HIGH_RISK_DOMAIN_AGE_DAYS) {
                $signals[] = 'new_domain_30_days';
            } elseif ($domainAgeDays <= self::MEDIUM_RISK_DOMAIN_AGE_DAYS) {
                $signals[] = 'new_domain_90_days';
            }
        }

        if (is_string($whois['expiresAt'] ?? null)) {
            $expiresAt = Carbon::parse($whois['expiresAt']);
            $daysToExpiry = Carbon::now()->diffInDays($expiresAt, false);

            if ($daysToExpiry < 0) {
                $signals[] = 'domain_expired';
            } elseif ($daysToExpiry <= self::EXPIRY_WARNING_DAYS) {
                $signals[] = 'domain_expires_soon';
            } elseif ($daysToExpiry <= self::EXPIRY_NOTICE_DAYS) {
                $signals[] = 'domain_expires_in_90_days';
            }
        }

        return $signals;
    }
}
