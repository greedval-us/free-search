<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

final readonly class SeoAuditContext
{
    public function __construct(
        public array $meta,
        public array $headings,
        public array $indexability,
        public array $robots,
        public array $sitemap,
        public array $performance,
        public array $security,
        public array $mobileFriendly,
        public array $pagination,
        public array $soft404,
        public array $quality,
        public array $international,
        public array $crawlBudget,
        public array $profile,
        public array $crawl,
        public array $sitemapAudit,
        public array $links = [],
    ) {}
}
