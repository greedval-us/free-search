<?php

namespace App\Modules\SiteIntel\Application\Support;

final class SeoAuditOptions
{
    public const MIN_CRAWL_LIMIT = 3;

    public const MAX_CRAWL_LIMIT = 20;

    public const DEFAULT_CRAWL_LIMIT = 8;

    public const AUTO = 'auto';

    public const PLATFORM_TYPES = [self::AUTO, 'generic', 'media-platform', 'content-site', 'storefront'];

    public static function forcedProfile(?string $value): ?string
    {
        return $value === self::AUTO || $value === '' ? null : $value;
    }

    /** @return array<string, mixed> */
    public static function forPage(): array
    {
        return [
            'defaults' => ['crawlLimit' => self::DEFAULT_CRAWL_LIMIT, 'platformType' => self::AUTO],
            'crawlLimit' => ['min' => self::MIN_CRAWL_LIMIT, 'max' => self::MAX_CRAWL_LIMIT],
            'presets' => [5, self::DEFAULT_CRAWL_LIMIT, 12, self::MAX_CRAWL_LIMIT],
            'platforms' => self::PLATFORM_TYPES,
        ];
    }
}
