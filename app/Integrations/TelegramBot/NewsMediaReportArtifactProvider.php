<?php

namespace App\Integrations\TelegramBot;

use App\Models\NewsMediaScheduledReport;
use App\Models\ScheduledReport;

/** @extends SavedReportArtifactProvider<NewsMediaScheduledReport> */
final readonly class NewsMediaReportArtifactProvider extends SavedReportArtifactProvider
{
    public function key(): string
    {
        return 'news_media_report';
    }

    protected function model(): string
    {
        return NewsMediaScheduledReport::class;
    }

    protected function filenamePrefix(): string
    {
        return 'news-media-report';
    }

    protected function view(ScheduledReport $report): string
    {
        return 'reports.news-media-intel.analytics';
    }

    protected function listingColumns(): array
    {
        return ['id', 'schedule_id', 'query', 'completed_at'];
    }

    protected function label(ScheduledReport $report): string
    {
        return $report->query.' / '.$report->completed_at?->setTimezone($this->timezone($report))->format($this->reportsConfig->generatedAtFormat());
    }
}
