<?php

namespace App\Modules\NewsMediaIntel\Application\Services\Marketing;

use App\Modules\NewsMediaIntel\Application\Services\NewsMediaIntel\NewsSentimentAnalyzer;
use App\Modules\NewsMediaIntel\Application\Services\NewsMediaIntel\NewsTimelineBuilder;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsMarketingLookupDTO;
use Carbon\CarbonImmutable;

final readonly class NewsMarketingAnalyticsService
{
    private const AUXILIARY_RESULT_LIMIT = 30;

    private const PUBLISHER_EVIDENCE_LIMIT = 5;

    public function __construct(
        private MarketingSearch $search,
        private NewsSentimentAnalyzer $sentiment,
        private NewsTimelineBuilder $timeline,
        private MarketingBrandComparison $brands,
        private MarketingContentAnalyzer $content,
        private MarketingVisibility $visibility,
    ) {}

    public function analyze(NewsMarketingLookupDTO $lookup): array
    {
        $sample = $this->search->collect($lookup);
        $sets = $sample['sets'];
        $results = $sample['results'];
        $mentions = array_column($sets, 'mention');
        $now = CarbonImmutable::now('UTC');
        $stats = MarketingPublicationStats::fromSample($sets, $now);
        $publishers = $this->publishers($sets);
        $comparison = $this->brands->build($lookup, $mentions);
        $suggestions = $this->uniqueValues($results, 'suggestions');
        $topics = $this->content->topics($mentions);
        $questions = $this->content->questions($mentions, $suggestions);

        return [
            'query' => trim($lookup->query),
            'checkedAt' => $now->toIso8601String(),
            'options' => $sample['options'],
            'summary' => [
                'mentions' => count($mentions),
                'newsMentions' => $stats->news,
                'generalMentions' => $stats->general,
                'publishers' => count($publishers),
                'knownDates' => $stats->dated,
                'undatedMentions' => count($mentions) - $stats->dated - $stats->future,
                'futureDates' => $stats->future,
                'freshMentions' => $stats->fresh,
                'freshnessPercent' => $stats->freshnessPercent(),
                'entityMatches' => $comparison['totalMatches'],
                'sentiment' => $this->sentiment->summarize($mentions)->toArray(),
            ],
            'mentions' => array_map(static fn (array $set): array => [
                ...$set['mention']->toArray(),
                'engines' => $set['engines'],
                'categories' => $set['categories'],
                'publisher' => MarketingMentionSet::host($set['mention']->link),
            ], $sets),
            'coverage' => $sample['coverage'],
            'suggestions' => $suggestions,
            'corrections' => $this->uniqueValues($results, 'corrections'),
            'answers' => $this->uniqueValues($results, 'answers'),
            'infoboxes' => $this->uniqueValues($results, 'infoboxes'),
            'publishers' => $publishers,
            'brandComparison' => $comparison,
            'topics' => $topics,
            'questions' => $questions,
            'contentOpportunities' => $this->content->opportunities($topics, $questions, $publishers, $comparison, count($mentions)),
            'visibility' => $this->visibility->build($lookup->domain, $sets),
            'timeline' => array_map(static fn ($point): array => $point->toArray(), $this->timeline->build($stats->datedNews)),
        ];
    }

    private function publishers(array $sets): array
    {
        $buckets = [];
        foreach ($sets as $set) {
            $mention = $set['mention'];
            $host = MarketingMentionSet::host($mention->link);
            if ($host === '') {
                continue;
            }
            $buckets[$host] ??= ['host' => $host, 'count' => 0, 'types' => [], 'engines' => [], 'evidenceUrls' => []];
            $buckets[$host]['count']++;
            $buckets[$host]['types'] = array_values(array_unique([...$buckets[$host]['types'], ...$set['categories']]));
            $buckets[$host]['engines'] = array_values(array_unique([...$buckets[$host]['engines'], ...$set['engines']]));
            $buckets[$host]['evidenceUrls'] = array_slice(array_values(array_unique([...$buckets[$host]['evidenceUrls'], $mention->link])), 0, self::PUBLISHER_EVIDENCE_LIMIT);
        }
        $rows = array_values($buckets);
        foreach ($rows as &$row) {
            $row['share'] = MarketingMentionSet::percent($row['count'], count($sets));
        }
        unset($row);
        usort($rows, static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcmp($a['host'], $b['host']));

        return $rows;
    }

    private function uniqueValues(array $results, string $field): array
    {
        $items = array_merge(...array_column($results, $field));
        $seen = $result = [];
        foreach ($items as $item) {
            $key = is_string($item) ? mb_strtolower(trim($item)) : serialize($item);
            if ($key !== '' && ! isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $item;
            }
        }

        return array_slice($result, 0, self::AUXILIARY_RESULT_LIMIT);
    }
}
