<?php

namespace App\Modules\Telegram\Analytics;

use Carbon\Carbon;

final class TelegramAnalyticsAggregate
{
    private const COUNTERS = ['views', 'forwards', 'replies', 'reactions', 'gifts'];

    private array $totals = [
        'messages' => 0,
        'views' => 0,
        'forwards' => 0,
        'replies' => 0,
        'reactions' => 0,
        'gifts' => 0,
        'mediaPosts' => 0,
    ];

    private array $mediaCounts = [];

    private array $reactionCounts = [];

    public function __construct(
        private array $timeline,
        private readonly string $groupBy,
        private readonly string $timezone,
        private readonly int $distributionLimit,
    ) {}

    public function add(array $item, array $metrics): void
    {
        $this->totals['messages']++;
        foreach (self::COUNTERS as $counter) {
            $this->totals[$counter] += $metrics[$counter];
        }

        $mediaType = $metrics['mediaType'];
        if ($mediaType !== 'none') {
            $this->totals['mediaPosts']++;
            $this->mediaCounts[$mediaType] = ($this->mediaCounts[$mediaType] ?? 0) + 1;
        }

        foreach ($item['reactions'] ?? [] as $reaction) {
            $count = max(0, (int) ($reaction['count'] ?? 0));
            $reactionLabel = trim((string) ($reaction['emoji'] ?? $reaction['key'] ?? 'Reaction'));

            if ($reactionLabel === '') {
                $reactionLabel = 'Reaction';
            }

            $this->reactionCounts[$reactionLabel] = ($this->reactionCounts[$reactionLabel] ?? 0) + $count;
        }

        $format = match ($this->groupBy) {
            'hour' => 'Y-m-d H:00',
            'day' => 'Y-m-d',
            default => null,
        };
        if ($format === null) {
            return;
        }

        $key = Carbon::createFromTimestamp($metrics['date'], $this->timezone)->format($format);
        if (! isset($this->timeline[$key])) {
            return;
        }

        $this->timeline[$key]['messages']++;
        foreach (self::COUNTERS as $counter) {
            $this->timeline[$key][$counter] += $metrics[$counter];
        }
        $this->timeline[$key]['media'] += $mediaType !== 'none' ? 1 : 0;
        $this->timeline[$key]['interactions'] += $metrics['interactions'];
    }

    public function totals(int $uniqueAuthors): array
    {
        $totals = $this->totals;
        $messages = max(1, $totals['messages']);
        $interactions = $totals['forwards'] + $totals['replies'] + $totals['reactions'] + $totals['gifts'];

        return [
            ...$totals,
            'uniqueAuthors' => $uniqueAuthors,
            'avgViewsPerPost' => round($totals['views'] / $messages, 2),
            'avgInteractionsPerPost' => round($interactions / $messages, 2),
        ];
    }

    public function timeline(): array
    {
        ksort($this->timeline);

        return array_values($this->timeline);
    }

    public function topMedia(): array
    {
        return $this->buildDistribution($this->mediaCounts);
    }

    public function topReactions(): array
    {
        return $this->buildDistribution($this->reactionCounts);
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<int, array<string, mixed>>
     */
    private function buildDistribution(array $counts): array
    {
        arsort($counts);
        $total = array_sum($counts);
        $distribution = [];

        foreach (array_slice($counts, 0, $this->distributionLimit, true) as $label => $count) {
            $distribution[] = [
                'key' => $label,
                'label' => $label,
                'count' => $count,
                'share' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }

        return $distribution;
    }
}
