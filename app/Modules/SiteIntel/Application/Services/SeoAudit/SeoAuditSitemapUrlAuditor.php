<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

use App\Modules\SiteIntel\Application\Contracts\SeoAuditHttpFetcherInterface;

final class SeoAuditSitemapUrlAuditor
{
    private const MAX_SAMPLED_URLS = 15;

    private const EXTRA_SAMPLE_URLS = 2;

    public function __construct(
        private readonly SeoAuditHttpFetcherInterface $httpFetcher,
    ) {}

    /**
     * @param  array<string, mixed>  $sitemap
     * @return array<string, mixed>
     */
    public function auditIfAvailable(array $sitemap, int $crawlLimit): array
    {
        $source = (string) ($sitemap['url'] ?? '');
        if (($sitemap['available'] ?? false) !== true) {
            return ['source' => $source, 'sampled' => 0, 'non200' => [], 'checked' => []];
        }

        return $this->audit($source, min(self::MAX_SAMPLED_URLS, $crawlLimit + self::EXTRA_SAMPLE_URLS));
    }

    /**
     * @return array<string, mixed>
     */
    public function audit(string $sitemapUrl, int $limit = self::MAX_SAMPLED_URLS): array
    {
        $fetch = $this->httpFetcher->fetch($sitemapUrl);
        $xml = (string) ($fetch['body'] ?? '');

        $urls = $this->extractLocUrls($xml, $limit);
        $checked = [];
        $non200 = [];

        foreach ($urls as $url) {
            $page = $this->httpFetcher->fetch($url);
            $status = (int) ($page['status'] ?? 0);
            $item = [
                'url' => $url,
                'status' => $status,
            ];
            $checked[] = $item;

            if ($status < 200 || $status >= 300) {
                $non200[] = $item;
            }
        }

        return [
            'source' => $sitemapUrl,
            'sampled' => count($checked),
            'non200' => $non200,
            'checked' => $checked,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function extractLocUrls(string $xml, int $limit): array
    {
        if ($xml === '') {
            return [];
        }

        preg_match_all('/<loc>(.*?)<\/loc>/is', $xml, $matches);
        $urls = [];
        foreach (($matches[1] ?? []) as $raw) {
            $url = trim(strip_tags(html_entity_decode((string) $raw)));
            if ($url === '' || ! str_starts_with($url, 'http')) {
                continue;
            }
            $urls[] = $url;
            if (count($urls) >= $limit) {
                break;
            }
        }

        return array_values(array_unique($urls));
    }
}
