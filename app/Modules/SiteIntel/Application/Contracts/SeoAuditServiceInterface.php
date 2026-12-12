<?php

namespace App\Modules\SiteIntel\Application\Contracts;

use App\Modules\SiteIntel\Application\Support\SeoAuditOptions;
use App\Modules\SiteIntel\DTO\Result\SeoAuditResultDTO;

interface SeoAuditServiceInterface
{
    public function audit(string $url, int $crawlLimit = SeoAuditOptions::DEFAULT_CRAWL_LIMIT, ?string $platformType = null): SeoAuditResultDTO;
}
