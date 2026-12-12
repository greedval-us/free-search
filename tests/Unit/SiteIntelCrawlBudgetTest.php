<?php

namespace Tests\Unit;

use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditContext;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditCrawlBudgetAnalyzer;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditRecommendationBuilder;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditScoreCalculator;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditScoringProfilePolicy;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditSignalResolver;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditTechnicalThresholds;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class SiteIntelCrawlBudgetTest extends TestCase
{
    private const LOG_PATH = __DIR__.'/../Fixtures/site-intel-vhosts.txt';

    protected function setUp(): void
    {
        CarbonImmutable::setTestNow('2026-10-09 10:00:00 UTC');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
    }

    public function test_missing_or_unrelated_logs_never_penalize_the_audited_site(): void
    {
        $missing = (new SeoAuditCrawlBudgetAnalyzer(__DIR__.'/missing-access.log'))->analyze('example.org');
        $otherHosts = (new SeoAuditCrawlBudgetAnalyzer(self::LOG_PATH))->analyze('example.org');

        $this->assertSame($missing, $otherHosts);
        $this->assertSame('unavailable', $missing['source']);
        $this->assertSame('example.org', $missing['host']);
        $this->assertSame(7, $missing['periodDays']);
        $this->assertSame(0, $missing['botHits']);
        $this->assertSame([], $missing['topBotAgents']);
        $this->assertSame(['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0], $missing['statusBuckets']);
        $this->assertBudgetEffects($missing, 100, [], ['maintain_current_setup']);
        $this->assertBudgetEffects(['source' => 'request_logs', 'botHits' => 0, 'statusBuckets' => ['5xx' => 2]],
            100, [], ['maintain_current_setup']);
    }

    public function test_only_recent_matching_vhost_records_contribute_to_bot_counts(): void
    {
        $budget = (new SeoAuditCrawlBudgetAnalyzer(self::LOG_PATH))->analyze('bots.example.org');

        $this->assertSame('access_log', $budget['source']);
        $this->assertSame(3, $budget['botHits']);
        $this->assertSame(['2xx' => 1, '3xx' => 1, '4xx' => 0, '5xx' => 1], $budget['statusBuckets']);
        $this->assertSame([['agent' => 'googlebot', 'count' => 2], ['agent' => 'other-bot', 'count' => 1]], $budget['topBotAgents']);
        $this->assertBudgetEffects($budget, 95, ['crawl_budget_bot_5xx'], ['reduce_bot_5xx_errors']);
    }

    public function test_known_traffic_with_zero_bots_is_distinct_from_unavailable_data(): void
    {
        $budget = (new SeoAuditCrawlBudgetAnalyzer(self::LOG_PATH))->analyze('humans.example.org');

        $this->assertSame('access_log', $budget['source']);
        $this->assertSame(0, $budget['botHits']);
        $this->assertBudgetEffects($budget, 97, ['crawl_budget_no_bot_hits'], ['verify_bot_access_in_logs']);
    }

    private function assertBudgetEffects(array $budget, int $value, array $signals, array $recommendations): void
    {
        $input = [
            'meta' => ['titleLength' => 40, 'descriptionLength' => 100],
            'headings' => ['h1' => 1], 'indexability' => ['indexable' => true],
            'robots' => ['available' => true], 'sitemap' => ['available' => true],
            'performance' => [], 'security' => ['https' => true], 'mobileFriendly' => ['isResponsive' => true],
            'pagination' => [], 'soft404' => [], 'quality' => [], 'international' => [],
            'crawlBudget' => $budget, 'profile' => [], 'crawl' => [], 'sitemapAudit' => [],
        ];
        $findings = (new SeoAuditSignalResolver(new SeoAuditTechnicalThresholds))->resolve(new SeoAuditContext(...$input));
        $score = (new SeoAuditScoreCalculator(new SeoAuditScoringProfilePolicy))->calculate($findings, 'generic');
        $items = (new SeoAuditRecommendationBuilder)->build($findings);

        $this->assertSame($value, $score['value']);
        $this->assertSame($signals, $score['signals']);
        $this->assertSame($recommendations, array_column($items, 'key'));
    }
}
