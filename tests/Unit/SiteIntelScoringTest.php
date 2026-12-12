<?php

namespace Tests\Unit;

use App\Modules\SiteIntel\Application\Services\DomainLite\DomainLiteRiskScoreCalculator;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditContext;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditRecommendationBuilder;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditScoreCalculator;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditScoringProfilePolicy;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditSignalResolver;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditTechnicalThresholds;
use App\Modules\SiteIntel\Application\Services\SiteHealth\SiteHealthScoreCalculator;
use App\Modules\SiteIntel\Application\Services\SiteIntelAnalytics\SiteIntelAnalyticsScoreCalculator;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class SiteIntelScoringTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_domain_risk_score_uses_centralized_signal_points(): void
    {
        $result = (new DomainLiteRiskScoreCalculator)->calculate([], []);

        $this->assertSame(83, $result['score']);
        $this->assertSame('high', $result['level']);
        $this->assertSame(25, $result['breakdown'][0]['points']);
        $this->assertContains('whois_unavailable', $result['signals']);
    }

    public function test_domain_risk_score_keeps_healthy_domain_at_zero(): void
    {
        Carbon::setTestNow('2026-09-07 12:00:00');

        $result = (new DomainLiteRiskScoreCalculator)->calculate([
            'a' => ['203.0.113.10'],
            'aaaa' => [],
            'ns' => ['ns1.example.test'],
            'mx' => ['mail.example.test'],
            'emailSecurity' => [
                'hasSpf' => true,
                'spfPolicy' => ['allQualifier' => '-', 'includeCount' => 0],
                'hasDmarc' => true,
                'dmarcPolicy' => ['policy' => 'reject', 'percentage' => 100],
            ],
            'dnssec' => ['enabled' => true],
        ], [
            'available' => true,
            'createdAt' => '2024-01-01T00:00:00+00:00',
            'expiresAt' => '2027-09-07T00:00:00+00:00',
        ]);

        $this->assertSame(0, $result['score']);
        $this->assertSame('low', $result['level']);
        $this->assertSame([], $result['signals']);
    }

    public function test_site_health_score_applies_shared_signal_penalties(): void
    {
        $result = (new SiteHealthScoreCalculator)->calculate(
            dns: [],
            http: ['finalStatus' => 500, 'finalUrl' => 'http://example.test', 'totalRedirects' => 4],
            ssl: ['available' => false],
            securityHeaders: ['content-security-policy' => ['present' => false]],
        );

        $this->assertSame(14, $result['value']);
        $this->assertSame('low', $result['level']);
        $this->assertSame([
            'no_dns_records',
            'http_error_status',
            'final_url_not_https',
            'too_many_redirects',
            'missing_content_security_policy',
        ], $result['signals']);
    }

    public function test_recommendation_impact_uses_the_actual_penalties_and_caps(): void
    {
        Carbon::setTestNow('2026-09-07 12:00:00');
        $calculator = new SiteIntelAnalyticsScoreCalculator;
        $health = ['score' => (new SiteHealthScoreCalculator)->calculate(
            ['a' => ['203.0.113.10']], ['finalStatus' => 200, 'finalUrl' => 'http://example.org'], [], []
        )];
        $dns = ['a' => ['203.0.113.10'], 'ns' => ['ns'], 'mx' => ['mail'], 'dnssec' => ['enabled' => true]];
        foreach ([-1 => 20, 15 => 10, 60 => 5] as $days => $delta) {
            $domain = ['risk' => (new DomainLiteRiskScoreCalculator)->calculate($dns, [
                'available' => true, 'expiresAt' => Carbon::now()->addDays($days)->toIso8601String(),
            ])];
            $this->assertSame(['renew_domain_early' => $delta, 'enforce_https' => 10], $calculator->impact(
                $health, $domain, ['renew_domain_early', 'enforce_https', 'unknown']
            ));
        }

        $capped = ['risk' => (new DomainLiteRiskScoreCalculator)->calculate([], ['expiresAt' => '2026-09-01'])];
        $this->assertSame(['renew_domain_early' => 9], $calculator->impact($health, $capped, ['renew_domain_early']));
        $this->assertSame([], $calculator->impact(['score' => ['value' => 30]], [], ['enforce_https']));
    }

    public function test_seo_score_preserves_profile_weighting_and_bonus(): void
    {
        $context = new SeoAuditContext(
            meta: ['titleLength' => 0, 'descriptionLength' => 100],
            headings: ['h1' => 1],
            indexability: ['indexable' => true],
            robots: ['available' => true],
            sitemap: ['available' => true],
            performance: [
                'ttfbMsApprox' => 1500,
                'pageSizeKb' => 1600,
                'renderBlocking' => ['total' => 7],
            ],
            security: ['https' => true, 'mixedContent' => false],
            mobileFriendly: ['isResponsive' => true],
            pagination: ['isPaginated' => false],
            soft404: ['detected' => false],
            quality: [
                'anchors' => ['empty' => 0],
                'accessibility' => ['imagesWithoutAlt' => 0],
                'content' => ['thinContent' => false, 'lowTextRatio' => true],
                'linkGraph' => ['orphanRisk' => false],
                'htmlValidation' => ['issueCount' => 0],
            ],
            international: ['missingReciprocal' => [], 'missingXDefault' => []],
            crawlBudget: ['source' => 'access_log', 'botHits' => 1, 'statusBuckets' => ['5xx' => 1]],
            profile: ['key' => 'media-platform'],
            crawl: [
                'duplicates' => ['titles' => []],
                'canonicalAudit' => ['missing' => []],
                'hreflangAudit' => ['duplicateLangTags' => [], 'pagesWithoutSelfReference' => ['/en']],
            ],
            sitemapAudit: ['non200' => []],
        );

        $signals = (new SeoAuditSignalResolver(new SeoAuditTechnicalThresholds))->resolve($context);
        $result = (new SeoAuditScoreCalculator(new SeoAuditScoringProfilePolicy))->calculate($signals, $context->profile['key']);

        $this->assertSame(82, $result['value']);
        $this->assertSame('high', $result['level']);
        $this->assertContains('render_blocking_resources', $result['signals']);
        $this->assertNotContains('hreflang_missing_self_reference', $result['signals']);
        $recommendations = (new SeoAuditRecommendationBuilder)->build($signals);
        $this->assertContains('fix_hreflang_self_reference', array_column($recommendations, 'key'));
        $this->assertSame('improve_title_length', $recommendations[0]['key']);
    }
}
