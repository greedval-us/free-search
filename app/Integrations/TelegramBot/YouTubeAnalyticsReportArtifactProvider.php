<?php

namespace App\Integrations\TelegramBot;

use App\Models\ScheduledReport;
use App\Models\YouTubeAnalyticsReport;

/** @extends FeatureReportArtifactProvider<YouTubeAnalyticsReport> */
final readonly class YouTubeAnalyticsReportArtifactProvider extends FeatureReportArtifactProvider
{
    public function key(): string
    {
        return 'youtube_analytics_report';
    }

    protected function model(): string
    {
        return YouTubeAnalyticsReport::class;
    }

    protected function feature(): string
    {
        return 'youtube.analytics';
    }

    protected function filenamePrefix(): string
    {
        return 'youtube-analytics';
    }

    protected function view(ScheduledReport $report): string
    {
        return 'reports.youtube.analytics';
    }
}
