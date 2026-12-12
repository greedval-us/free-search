<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

final readonly class SeoAuditPageAnalyzer
{
    public function __construct(
        private SeoAuditContentExtractor $content,
        private SeoAuditTechnicalSignalsResolver $technical,
        private SeoAuditQualityAnalyzer $quality,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     * @return array{
     *     meta: array, headings: array, links: array, indexability: array, performance: array,
     *     security: array, mobileFriendly: array, pagination: array, soft404: array, quality: array
     * }
     */
    public function analyze(array $response, string $finalUrl, string $host): array
    {
        $html = (string) ($response['body'] ?? '');
        $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
        $meta = $this->content->extractMeta($html);

        return [
            'meta' => $meta,
            'headings' => $this->content->extractHeadings($html),
            'links' => $this->content->extractLinks($html, $host),
            'indexability' => $this->technical->resolveIndexability($headers, $meta),
            'performance' => $this->technical->estimatePerformance($response),
            'security' => $this->technical->resolveSecurity($finalUrl, $html, $headers),
            'mobileFriendly' => $this->technical->resolveMobileFriendly($html),
            'pagination' => $this->technical->resolvePaginationSignals($html),
            'soft404' => $this->technical->detectSoft404($html, (int) ($response['status'] ?? 0)),
            'quality' => $this->quality->analyze($html, $finalUrl),
        ];
    }
}
