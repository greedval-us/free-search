<?php

namespace App\Modules\SiteIntel\Application\Services;

use App\Modules\SiteIntel\Application\Contracts\SeoAuditHttpFetcherInterface;
use App\Modules\SiteIntel\Application\Contracts\SeoAuditServiceInterface;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditContext;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditCrawlerInspector;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditPageAnalyzer;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditProfileResolver;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditRecommendationBuilder;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditScoreCalculator;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditSignalResolver;
use App\Modules\SiteIntel\Application\Support\SeoAuditOptions;
use App\Modules\SiteIntel\DTO\Result\SeoAuditResultDTO;
use Carbon\Carbon;

final readonly class SeoAuditService implements SeoAuditServiceInterface
{
    public function __construct(
        private SeoAuditHttpFetcherInterface $httpFetcher,
        private SeoAuditPageAnalyzer $pageAnalyzer,
        private SeoAuditCrawlerInspector $crawlerInspector,
        private SeoAuditProfileResolver $profileResolver,
        private SeoAuditSignalResolver $signalResolver,
        private SeoAuditScoreCalculator $scoreCalculator,
        private SeoAuditRecommendationBuilder $recommendationBuilder,
    ) {}

    public function audit(string $url, int $crawlLimit = SeoAuditOptions::DEFAULT_CRAWL_LIMIT, ?string $platformType = null): SeoAuditResultDTO
    {
        $final = $this->httpFetcher->fetch($url);
        $finalUrl = (string) ($final['url'] ?? $url);
        $host = (string) parse_url($finalUrl, PHP_URL_HOST);

        $page = $this->pageAnalyzer->analyze($final, $finalUrl, $host);
        $site = $this->crawlerInspector->inspect($finalUrl, $host, $crawlLimit);
        $profile = $this->profileResolver->resolve($page['performance'], $page['quality'], $site['crawl'], $platformType);
        $context = new SeoAuditContext(...$page, ...$site, profile: $profile);
        $signals = $this->signalResolver->resolve($context);

        return new SeoAuditResultDTO([
            'target' => [
                'input' => $url,
                'finalUrl' => $finalUrl,
                'host' => $host,
            ],
            'checkedAt' => Carbon::now()->toIso8601String(),
            'status' => [
                'httpCode' => (int) ($final['status'] ?? 0),
                'responseTimeMs' => (int) ($final['responseTimeMs'] ?? 0),
            ],
            ...get_object_vars($context),
            'score' => $this->scoreCalculator->calculate($signals, $profile['key']),
            'recommendations' => $this->recommendationBuilder->build($signals),
        ]);
    }
}
