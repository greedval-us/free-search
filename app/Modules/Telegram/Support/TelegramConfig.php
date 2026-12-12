<?php

declare(strict_types=1);

namespace App\Modules\Telegram\Support;

final readonly class TelegramConfig
{
    public const DEFAULT_PARSER_RANGE_DAYS = 31;

    public function __construct(
        private string $timezone,
        private TelegramAnalyticsConfig $analytics,
        private TelegramFraudConfig $fraud,
        private TelegramScoreProfiles $scoring,
        private TelegramSearchConfig $search,
        private int $parserCustomRangeMaxDays,
    ) {}

    public function timezone(): string
    {
        return $this->timezone;
    }

    public function analyticsSummaryCacheTtlSeconds(): int
    {
        return $this->analytics->summaryCacheTtlSeconds;
    }

    public function analyticsFetchMaxPages(): int
    {
        return $this->analytics->fetchMaxPages;
    }

    public function analyticsFetchPageLimit(): int
    {
        return $this->analytics->fetchPageLimit;
    }

    public function analyticsGroupByHourThresholdHours(): int
    {
        return $this->analytics->groupByHourThresholdHours;
    }

    public function analyticsPeriodMaxDays(): int
    {
        return $this->analytics->periodMaxDays;
    }

    public function analyticsPeriodMinDays(): int
    {
        return $this->analytics->periodMinDays;
    }

    /** @return list<int> */
    public function analyticsPeriodDays(): array
    {
        return $this->analytics->periodDays();
    }

    public function analyticsCustomRangeMaxDays(): int
    {
        return $this->analytics->customRangeMaxDays;
    }

    public function analyticsTopPostsLimit(): int
    {
        return $this->analytics->topPostsLimit;
    }

    public function analyticsTopDistributionLimit(): int
    {
        return $this->analytics->topDistributionLimit;
    }

    public function analyticsAudienceTopAuthorsShareLimit(): int
    {
        return $this->analytics->audienceTopAuthorsShareLimit;
    }

    public function analyticsAudienceMostActiveHoursLimit(): int
    {
        return $this->analytics->audienceMostActiveHoursLimit;
    }

    public function analyticsAudienceHourMin(): int
    {
        return $this->analytics->audienceHourMin;
    }

    public function analyticsAudienceHourMax(): int
    {
        return $this->analytics->audienceHourMax;
    }

    /**
     * @return array<string, mixed>
     */
    public function analyticsFraudPostRules(): array
    {
        return $this->fraud->postRules;
    }

    /**
     * @return array<string, mixed>
     */
    public function analyticsFraudTriggerRules(): array
    {
        return $this->fraud->triggerRules;
    }

    public function analyticsFraudSuspiciousPostExcerptLength(): int
    {
        return $this->fraud->suspiciousPostExcerptLength;
    }

    public function analyticsFraudSuspiciousPostsLimit(): int
    {
        return $this->fraud->suspiciousPostsLimit;
    }

    public function analyticsFraudRiskMaxScore(): int
    {
        return $this->fraud->riskMaxScore;
    }

    public function analyticsFraudRiskMediumThreshold(): int
    {
        return $this->fraud->riskMediumThreshold;
    }

    public function analyticsFraudRiskHighThreshold(): int
    {
        return $this->fraud->riskHighThreshold;
    }

    /**
     * @return array<string, array{views: float, forwards: float, replies: float, reactions: float, gifts: float}>
     */
    public function analyticsScoreProfiles(): array
    {
        return $this->scoring->profiles;
    }

    /** @return list<string> */
    public function analyticsScorePriorities(): array
    {
        return array_keys($this->scoring->profiles);
    }

    public function searchMessagesLimitDefault(): int
    {
        return $this->search->messagesLimitDefault;
    }

    public function searchMessagesLimitMax(): int
    {
        return $this->search->messagesLimitMax;
    }

    public function searchCommentsLimitDefault(): int
    {
        return $this->search->commentsLimitDefault;
    }

    public function searchCommentsLimitMax(): int
    {
        return $this->search->commentsLimitMax;
    }

    public function parserCustomRangeMaxDays(): int
    {
        return $this->parserCustomRangeMaxDays;
    }
}
