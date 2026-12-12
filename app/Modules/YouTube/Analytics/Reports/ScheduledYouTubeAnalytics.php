<?php

namespace App\Modules\YouTube\Analytics\Reports;

use App\Modules\YouTube\Analytics\YouTubeAnalyticsReportBuilder;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class ScheduledYouTubeAnalytics
{
    public function __construct(
        private readonly ScheduledYouTubeVideoCollector $collector,
        private readonly YouTubeAnalyticsReportBuilder $reportBuilder,
    ) {}

    /**
     * Statistics are current lifetime totals of public videos published within the
     * requested interval. They do not measure changes in views during that interval.
     *
     * @return array<string, mixed>
     */
    public function build(string $channelInput, CarbonImmutable $from, CarbonImmutable $to, string $timezone): array
    {
        if ($from->greaterThan($to)) {
            throw new InvalidArgumentException('The report start must precede its end.');
        }

        $localFrom = $from->setTimezone($timezone);
        $localTo = $to->setTimezone($timezone);
        $source = $this->collector->collect($channelInput, $from->utc(), $to->utc());
        $summary = $this->reportBuilder->summary($source['videos'], timezone: $timezone);
        $missingMetrics = $this->applyMissingMetrics($summary, $source['videos'], $timezone);

        return [
            'mode' => 'channel',
            'channelId' => $source['channelId'],
            'channel' => $source['channel'],
            'video' => null,
            ...$summary,
            'range' => [
                'channelInput' => $source['channelInput'],
                'dateFrom' => $localFrom->format('Y-m-d\TH:i:s.uP'),
                'dateTo' => $localTo->format('Y-m-d\TH:i:s.uP'),
                'timezone' => $timezone,
                'periodDays' => max(1, (int) $localFrom->startOfDay()->diffInDays($localTo->startOfDay()) + 1),
            ],
            'methodology' => [
                'source' => 'youtube_data_api',
                'metricsBasis' => 'lifetime_statistics_of_public_videos_published_in_range',
                'description' => 'Current lifetime views, likes and comments of public videos published in the selected interval. These are not statistics gained during the interval or private YouTube Analytics API data.',
                'complete' => true,
                'statisticsComplete' => array_sum($missingMetrics) === 0,
                'missingMetricCounts' => $missingMetrics,
            ],
        ];
    }

    /**
     * Retain known sums while marking incomplete totals and daily points as unavailable.
     *
     * @param  array<string, mixed>  $summary
     * @param  list<array<string, mixed>>  $videos
     * @return array{likes: int, comments: int}
     */
    private function applyMissingMetrics(array &$summary, array $videos, string $timezone): array
    {
        $missing = ['likes' => 0, 'comments' => 0];
        $missingByDay = [];
        foreach ($videos as $video) {
            if ($video['likes'] !== null && $video['comments'] !== null) {
                continue;
            }
            $day = CarbonImmutable::parse($video['publishedAt'])->setTimezone($timezone)->toDateString();
            foreach (['likes', 'comments'] as $metric) {
                if ($video[$metric] === null) {
                    $missing[$metric]++;
                    $missingByDay[$day][$metric] = true;
                }
            }
        }

        foreach (['likes' => 'likeRate', 'comments' => 'commentRate'] as $metric => $rate) {
            $summary['totals'][$metric.'Known'] = $summary['totals'][$metric];
            if ($missing[$metric] > 0) {
                $summary['totals'][$metric] = null;
                $summary['totals']['avg'.ucfirst($metric)] = null;
                $summary['totals'][$rate] = null;
            }
        }
        if (array_sum($missing) > 0) {
            $summary['totals']['engagementRate'] = null;
            $summary['insights'] = array_values(array_filter($summary['insights'],
                static fn (array $insight): bool => $insight['key'] !== 'engagement'));
        }
        foreach ($summary['distribution']['timeline'] as &$row) {
            foreach (['likes', 'comments'] as $metric) {
                $row[$metric.'Known'] = $row[$metric];
                if (isset($missingByDay[$row['key']][$metric])) {
                    $row[$metric] = null;
                }
            }
        }
        unset($row);

        return $missing;
    }
}
