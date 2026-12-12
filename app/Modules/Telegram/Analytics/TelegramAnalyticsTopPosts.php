<?php

namespace App\Modules\Telegram\Analytics;

use SplMinHeap;

final class TelegramAnalyticsTopPosts
{
    private readonly SplMinHeap $posts;

    private int $position = 0;

    public function __construct(
        private readonly int $limit,
        private readonly TelegramAnalyticsPostMetricsBuilder $builder,
    ) {
        $this->posts = new SplMinHeap;
    }

    public function add(array $item, array $metrics, array $weights): void
    {
        $score = round($this->builder->calculateScore(
            $metrics['views'],
            $metrics['forwards'],
            $metrics['replies'],
            $metrics['reactions'],
            $metrics['gifts'],
            $weights,
        ), 2);

        // Rank by the displayed score. A later tie loses to an earlier post.
        if ($this->posts->count() >= $this->limit) {
            if ($score <= $this->posts->top()[0]) {
                return;
            }
            $this->posts->extract();
        }

        $this->posts->insert([$score, -$this->position++, $item, $metrics]);
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $rows = [];
        foreach (clone $this->posts as [$score, , $item, $metrics]) {
            $rows[] = $this->builder->buildTopPostRow($item, $metrics, $score);
        }

        return array_reverse($rows);
    }
}
