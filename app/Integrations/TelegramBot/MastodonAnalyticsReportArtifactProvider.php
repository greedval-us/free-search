<?php

namespace App\Integrations\TelegramBot;

use App\Models\MastodonAnalyticsReport;
use App\Models\ScheduledReport;

/** @extends FeatureReportArtifactProvider<MastodonAnalyticsReport> */
final readonly class MastodonAnalyticsReportArtifactProvider extends FeatureReportArtifactProvider
{
    public function key(): string
    {
        return 'mastodon_analytics_report';
    }

    protected function model(): string
    {
        return MastodonAnalyticsReport::class;
    }

    protected function feature(): string
    {
        return 'mastodon.analytics';
    }

    protected function filenamePrefix(): string
    {
        return 'mastodon-analytics';
    }

    protected function view(ScheduledReport $report): string
    {
        return 'reports.mastodon.analytics';
    }
}
