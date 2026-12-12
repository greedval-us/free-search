<?php

declare(strict_types=1);

namespace App\Modules\Telegram\Support;

final readonly class TelegramAnalyticsConfig
{
    public const DEFAULTS = [
        'period_min_days' => 1,
        'period_max_days' => 7,
        'custom_range_max_days' => 7,
        'summary_cache_ttl_seconds' => 60,
        'group_by_hour_threshold_hours' => 36,
        'top_posts_limit' => 5,
        'top_distribution_limit' => 5,
        'fetch' => ['max_pages' => 20, 'page_limit' => 100],
        'audience' => [
            'top_authors_share_limit' => 5,
            'most_active_hours_limit' => 3,
            'hour_min' => 0,
            'hour_max' => 23,
        ],
    ];

    private const PERIOD_PRESETS = [1, 3, 7];

    public int $periodMinDays;

    public int $periodMaxDays;

    public int $customRangeMaxDays;

    public int $summaryCacheTtlSeconds;

    public int $groupByHourThresholdHours;

    public int $topPostsLimit;

    public int $topDistributionLimit;

    public int $fetchMaxPages;

    public int $fetchPageLimit;

    public int $audienceTopAuthorsShareLimit;

    public int $audienceMostActiveHoursLimit;

    public int $audienceHourMin;

    public int $audienceHourMax;

    /** @param array<string, mixed> $settings */
    public function __construct(array $settings)
    {
        $this->periodMinDays = max(1, $settings['period_min_days']);
        $this->periodMaxDays = max($this->periodMinDays, $settings['period_max_days']);
        $this->customRangeMaxDays = max(1, $settings['custom_range_max_days']);
        $this->summaryCacheTtlSeconds = max(1, $settings['summary_cache_ttl_seconds']);
        $this->groupByHourThresholdHours = max(1, $settings['group_by_hour_threshold_hours']);
        $this->topPostsLimit = max(1, $settings['top_posts_limit']);
        $this->topDistributionLimit = max(1, $settings['top_distribution_limit']);
        $this->fetchMaxPages = max(1, $settings['fetch']['max_pages']);
        $this->fetchPageLimit = max(1, $settings['fetch']['page_limit']);
        $this->audienceTopAuthorsShareLimit = max(1, $settings['audience']['top_authors_share_limit']);
        $this->audienceMostActiveHoursLimit = max(1, $settings['audience']['most_active_hours_limit']);
        $this->audienceHourMin = $settings['audience']['hour_min'];
        $this->audienceHourMax = $settings['audience']['hour_max'];
    }

    /** @return list<int> */
    public function periodDays(): array
    {
        $days = [$this->periodMinDays];
        foreach (self::PERIOD_PRESETS as $preset) {
            if ($preset > $this->periodMinDays && $preset < $this->periodMaxDays) {
                $days[] = $preset;
            }
        }
        if ($this->periodMaxDays > $this->periodMinDays) {
            $days[] = $this->periodMaxDays;
        }

        return $days;
    }
}
