<?php

namespace App\Integrations\TelegramBot;

use App\Models\BlueskyAnalyticsReport;
use App\Models\ScheduledReport;

/** @extends FeatureReportArtifactProvider<BlueskyAnalyticsReport> */
final readonly class BlueskyAnalyticsReportArtifactProvider extends FeatureReportArtifactProvider
{
    public function key(): string
    {
        return 'bluesky_analytics_report';
    }

    protected function model(): string
    {
        return BlueskyAnalyticsReport::class;
    }

    protected function feature(): string
    {
        return 'bluesky.analytics';
    }

    protected function filenamePrefix(): string
    {
        return 'bluesky-analytics';
    }

    protected function view(ScheduledReport $report): string
    {
        return 'reports.bluesky.analytics';
    }
}
