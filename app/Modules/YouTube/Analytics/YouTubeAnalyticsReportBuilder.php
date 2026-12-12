<?php

namespace App\Modules\YouTube\Analytics;

use App\Modules\YouTube\Enums\YouTubeDurationBucket;
use Carbon\CarbonImmutable;

class YouTubeAnalyticsReportBuilder
{
    private const TOP_TAGS_LIMIT = 20;

    private const TOP_VIDEOS_LIMIT = 50;

    private const DEFAULT_LEADERS_LIMIT = 5;

    /**
     * @param  list<array<string, mixed>>  $videos
     * @param  array<string, mixed>|null  $focusVideo
     * @return array<string, mixed>
     */
    public function summary(array $videos, ?array $focusVideo = null, ?string $timezone = null): array
    {
        $totals = $this->totals($videos);
        $distribution = $this->distribution($videos, $timezone);
        $topVideos = $this->topBy($videos, 'views', self::TOP_VIDEOS_LIMIT);

        return [
            'totals' => $totals,
            'distribution' => $distribution,
            'leaders' => $this->leaders($videos, $topVideos),
            'insights' => $this->insights($topVideos[0] ?? null, $focusVideo, $totals['engagementRate'], $distribution['duration']),
            'topTags' => $this->topTags($videos),
            'topVideos' => $topVideos,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $videos
     * @return array<string, mixed>
     */
    private function totals(array $videos): array
    {
        if ($videos === []) {
            return $this->emptyTotals();
        }

        $views = array_sum(array_column($videos, 'views'));
        $likes = array_sum(array_column($videos, 'likes'));
        $comments = array_sum(array_column($videos, 'comments'));

        return [
            'videos' => count($videos),
            'views' => $views,
            'likes' => $likes,
            'comments' => $comments,
            'avgViews' => (int) round($views / count($videos)),
            'avgLikes' => (int) round($likes / count($videos)),
            'avgComments' => (int) round($comments / count($videos)),
            'medianViews' => $this->median(array_column($videos, 'views')),
            'engagementRate' => $views > 0 ? round((($likes + $comments) / $views) * 100, 2) : 0.0,
            'likeRate' => $views > 0 ? round(($likes / $views) * 100, 2) : 0.0,
            'commentRate' => $views > 0 ? round(($comments / $views) * 100, 2) : 0.0,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $videos
     * @return array<string, mixed>
     */
    private function distribution(array $videos, ?string $timezone): array
    {
        $timeline = [];
        $duration = YouTubeDurationBucket::emptyDistribution();
        $definition = [];
        $captions = ['with' => 0, 'without' => 0];

        foreach ($videos as $video) {
            $this->appendTimelineRow($timeline, $video, $timezone);

            $seconds = (int) ($video['durationSeconds'] ?? 0);
            $bucket = YouTubeDurationBucket::fromSeconds($seconds);
            $duration[$bucket->value]++;

            $quality = (string) ($video['definition'] ?? 'unknown');
            $definition[$quality] = ($definition[$quality] ?? 0) + 1;

            $captions[($video['caption'] ?? 'false') === 'true' ? 'with' : 'without']++;
        }

        ksort($timeline);

        return [
            'timeline' => array_values($timeline),
            'duration' => $duration,
            'definition' => $definition,
            'captions' => $captions,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $videos
     * @param  list<array<string, mixed>>  $topVideos
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function leaders(array $videos, array $topVideos): array
    {
        $leaders = ['byViews' => array_slice($topVideos, 0, self::DEFAULT_LEADERS_LIMIT)];
        foreach (['byLikes' => 'likes', 'byComments' => 'comments', 'byEngagement' => 'engagementRate'] as $key => $metric) {
            // A hidden counter cannot be ranked alongside known zeroes.
            $known = array_filter($videos, static fn (array $video): bool => isset($video[$metric]));
            $leaders[$key] = $this->topBy($known, $metric);
        }

        return $leaders;
    }

    /**
     * @param  array<int, array<string, mixed>>  $videos
     * @return array<int, array{tag: string, count: int}>
     */
    private function topTags(array $videos): array
    {
        $tags = [];

        foreach ($videos as $video) {
            foreach ((array) ($video['tags'] ?? []) as $tag) {
                $key = mb_strtolower(trim((string) $tag));
                if ($key === '') {
                    continue;
                }

                $tags[$key] = ($tags[$key] ?? 0) + 1;
            }
        }

        arsort($tags);

        return collect($tags)
            ->take(self::TOP_TAGS_LIMIT)
            ->map(fn (int $count, string $tag): array => ['tag' => $tag, 'count' => $count])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>|null  $top
     * @param  array<string, mixed>|null  $focusVideo
     * @param  array<string, int>  $duration
     * @return array<int, array<string, string>>
     */
    private function insights(?array $top, ?array $focusVideo, float $engagementRate, array $duration): array
    {
        if ($top === null) {
            return [];
        }

        $dominantDuration = array_keys($duration, max($duration), true)[0] ?? YouTubeDurationBucket::Medium->value;

        return array_values(array_filter([
            $focusVideo !== null ? [
                'key' => 'focus_video',
                'label' => 'Focus video',
                'value' => (string) $focusVideo['title'],
            ] : null,
            [
                'key' => 'top_video',
                'label' => 'Top video by views',
                'value' => (string) $top['title'],
            ],
            [
                'key' => 'engagement',
                'label' => 'Engagement rate',
                'value' => $engagementRate.'%',
            ],
            [
                'key' => 'duration_mix',
                'label' => 'Dominant duration',
                'value' => $dominantDuration,
            ],
        ]));
    }

    /**
     * @param  array<int, array<string, mixed>>  $videos
     * @return array<int, array<string, mixed>>
     */
    private function topBy(array $videos, string $field, int $limit = self::DEFAULT_LEADERS_LIMIT): array
    {
        usort($videos, fn (array $a, array $b): int => ($b[$field] ?? 0) <=> ($a[$field] ?? 0));

        return array_slice($videos, 0, $limit);
    }

    /**
     * @return array<string, int|float>
     */
    private function emptyTotals(): array
    {
        return [
            'videos' => 0,
            'views' => 0,
            'likes' => 0,
            'comments' => 0,
            'avgViews' => 0,
            'avgLikes' => 0,
            'avgComments' => 0,
            'medianViews' => 0,
            'engagementRate' => 0.0,
            'likeRate' => 0.0,
            'commentRate' => 0.0,
        ];
    }

    /**
     * @param  array<string, array{key: string, videos: int, views: int, likes: int, comments: int}>  $timeline
     */
    private function appendTimelineRow(array &$timeline, array $video, ?string $timezone = null): void
    {
        $publishedAt = (string) ($video['publishedAt'] ?? '');
        $day = $timezone !== null && $publishedAt !== ''
            ? CarbonImmutable::parse($publishedAt)->setTimezone($timezone)->toDateString()
            : substr($publishedAt, 0, 10);

        if ($day === '') {
            return;
        }

        $timeline[$day] ??= ['key' => $day, 'videos' => 0, 'views' => 0, 'likes' => 0, 'comments' => 0];
        $timeline[$day]['videos']++;
        $timeline[$day]['views'] += (int) ($video['views'] ?? 0);
        $timeline[$day]['likes'] += (int) ($video['likes'] ?? 0);
        $timeline[$day]['comments'] += (int) ($video['comments'] ?? 0);
    }

    /**
     * @param  array<int, int|float>  $values
     */
    private function median(array $values): int
    {
        $values = array_values(array_filter(array_map('intval', $values), fn (int $value): bool => $value >= 0));

        if ($values === []) {
            return 0;
        }

        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return $values[$middle];
        }

        return (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }
}
