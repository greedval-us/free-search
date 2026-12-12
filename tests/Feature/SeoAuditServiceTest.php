<?php

namespace Tests\Feature;

use App\Modules\SiteIntel\Application\Contracts\SeoAuditHttpFetcherInterface;
use App\Modules\SiteIntel\Application\Contracts\SeoAuditServiceInterface;
use App\Modules\SiteIntel\Application\Services\SeoAudit\SeoAuditCrawlBudgetAnalyzer;
use Tests\TestCase;

final class SeoAuditServiceTest extends TestCase
{
    public function test_audit_combines_original_page_and_crawl_data_on_the_final_host(): void
    {
        $input = 'https://example.test/start';
        $target = 'https://www.example.test/';
        $html = '<title>Audit</title><h1>Report</h1><a href="https://other.test/">Details</a>';
        $this->app->instance(SeoAuditCrawlBudgetAnalyzer::class, new SeoAuditCrawlBudgetAnalyzer(__DIR__.'/missing-access.log'));
        $this->mock(SeoAuditHttpFetcherInterface::class)->shouldReceive('fetch')->andReturnUsing(
            static function (string $url) use ($input, $target, $html): array {
                [$status, $body] = match ($url) {
                    $input, $target => [200, $html],
                    $target.'robots.txt' => [200, 'Sitemap: '.$target.'index.xml'],
                    $target.'index.xml' => [200, '<urlset><url><loc>'.$target.'missing</loc></url></urlset>'],
                    $target.'missing' => [404, ''],
                };

                return [
                    'url' => $url === $input ? $target : $url,
                    'status' => $status,
                    'headers' => ['X-Robots-Tag' => ['noindex']],
                    'body' => $body,
                    'responseTimeMs' => 25,
                    'error' => null,
                ];
            }
        );

        $result = app(SeoAuditServiceInterface::class)->audit($input, 3, 'storefront')->toArray();

        $this->assertSame(['input' => $input, 'finalUrl' => $target, 'host' => 'www.example.test'], $result['target']);
        $this->assertSame('Audit', $result['meta']['title']);
        $this->assertFalse($result['indexability']['indexable']);
        $this->assertSame(['internal' => 0, 'external' => 1, 'nofollow' => 0], $result['links']);
        $this->assertSame(1, $result['crawl']['scanned']);
        $this->assertSame(3, $result['crawl']['limit']);
        $this->assertSame($target.'index.xml', $result['sitemapAudit']['source']);
        $this->assertSame([['url' => $target.'missing', 'status' => 404]], $result['sitemapAudit']['non200']);
        $this->assertSame('storefront', $result['score']['profile']);
        $this->assertSame('title_length_out_of_range', $result['score']['signals'][0]);
        $this->assertContains('sitemap_non_200_urls', $result['score']['signals']);
        $this->assertSame('enable_indexing', $result['recommendations'][0]['key']);
    }
}
