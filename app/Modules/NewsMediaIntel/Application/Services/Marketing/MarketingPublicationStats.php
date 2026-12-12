<?php

namespace App\Modules\NewsMediaIntel\Application\Services\Marketing;

use App\Modules\NewsMediaIntel\Domain\DTO\NewsMentionDTO;
use Carbon\CarbonImmutable;

final readonly class MarketingPublicationStats
{
    private const FRESHNESS_DAYS = 7;

    /** @param list<NewsMentionDTO> $datedNews */
    private function __construct(
        public int $news,
        public int $general,
        public int $dated,
        public int $future,
        public int $fresh,
        public array $datedNews,
    ) {}

    public static function fromSample(array $sets, CarbonImmutable $now): self
    {
        $freshSince = $now->subDays(self::FRESHNESS_DAYS);
        $datedNews = [];
        $dated = $future = $fresh = $newsCount = $generalCount = 0;
        foreach ($sets as $set) {
            $mention = $set['mention'];
            $news = in_array('news', $set['categories'], true);
            $newsCount += (int) $news;
            $generalCount += (int) in_array('general', $set['categories'], true);
            $date = self::publicationDate($mention->publishedAt);
            if ($date === null) {
                continue;
            }
            if ($date->greaterThan($now)) {
                $future++;

                continue;
            }
            $dated++;
            if ($news) {
                $datedNews[] = $mention;
            }
            $fresh += (int) $date->greaterThanOrEqualTo($freshSince);
        }

        return new self($newsCount, $generalCount, $dated, $future, $fresh, $datedNews);
    }

    public function freshnessPercent(): ?float
    {
        return $this->dated > 0 ? MarketingMentionSet::percent($this->fresh, $this->dated) : null;
    }

    private static function publicationDate(string $raw): ?CarbonImmutable
    {
        if (trim($raw) === '') {
            return null;
        }
        $timestamp = strtotime($raw);
        if ($timestamp === false || gmdate('Y-m-d', $timestamp) === '1970-01-01') {
            return null;
        }

        return CarbonImmutable::createFromTimestampUTC($timestamp);
    }
}
