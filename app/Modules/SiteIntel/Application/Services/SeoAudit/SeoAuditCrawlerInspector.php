<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

use App\Modules\SiteIntel\Application\Contracts\SeoAuditHttpFetcherInterface;

final class SeoAuditCrawlerInspector
{
    public function __construct(
        private readonly SeoAuditHttpFetcherInterface $httpFetcher,
        private readonly SeoAuditRobotsRulesParser $robotsRulesParser,
        private readonly SeoAuditCrawlAnalyzer $crawlAnalyzer,
        private readonly SeoAuditInternationalAnalyzer $internationalAnalyzer,
        private readonly SeoAuditCrawlBudgetAnalyzer $crawlBudgetAnalyzer,
        private readonly SeoAuditSitemapUrlAuditor $sitemapUrlAuditor,
    ) {}

    /**
     * @return array{
     *     robots: array, sitemap: array, crawl: array, international: array, crawlBudget: array, sitemapAudit: array
     * }
     */
    public function inspect(string $finalUrl, string $host, int $crawlLimit): array
    {
        $scheme = (string) parse_url($finalUrl, PHP_URL_SCHEME);
        $origin = sprintf('%s://%s', $scheme !== '' ? $scheme : 'https', $host);
        $robots = $this->checkRobotsTxt($origin);
        $sitemap = $this->checkSitemap($origin, (string) ($robots['sitemapFromRobots'] ?? ''));
        $crawl = $this->crawlAnalyzer->analyze($finalUrl, $crawlLimit);

        return [
            'robots' => $robots,
            'sitemap' => $sitemap,
            'crawl' => $crawl,
            'international' => $this->internationalAnalyzer->analyze($crawl),
            'crawlBudget' => $this->crawlBudgetAnalyzer->analyze($host),
            'sitemapAudit' => $this->sitemapUrlAuditor->auditIfAvailable($sitemap, $crawlLimit),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function checkRobotsTxt(string $origin): array
    {
        $url = rtrim($origin, '/').'/robots.txt';
        $response = $this->httpFetcher->fetch($url);
        $content = $response['body'];

        $sitemapFromRobots = '';
        if ($content !== '' && preg_match('/^sitemap:\s*(.+)$/im', $content, $match) === 1) {
            $sitemapFromRobots = trim((string) ($match[1] ?? ''));
        }

        return [
            'url' => $url,
            'available' => $response['status'] >= 200 && $response['status'] < 400 && $content !== '',
            'status' => $response['status'],
            'content' => $content,
            'sitemapFromRobots' => $sitemapFromRobots,
            'rules' => $this->robotsRulesParser->parse($content),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function checkSitemap(string $origin, string $sitemapFromRobots): array
    {
        $candidate = $sitemapFromRobots !== '' ? $sitemapFromRobots : rtrim($origin, '/').'/sitemap.xml';
        $response = $this->httpFetcher->fetch($candidate);

        $urlCount = 0;
        if ($response['body'] !== '') {
            $urlCount = preg_match_all('/<url>/i', $response['body']) ?: 0;
            if ($urlCount === 0) {
                $urlCount = preg_match_all('/<sitemap>/i', $response['body']) ?: 0;
            }
        }

        return [
            'url' => $candidate,
            'available' => $response['status'] >= 200 && $response['status'] < 400 && $response['body'] !== '',
            'status' => $response['status'],
            'entries' => $urlCount,
        ];
    }
}
