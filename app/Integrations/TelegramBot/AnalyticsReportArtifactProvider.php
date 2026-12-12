<?php

namespace App\Integrations\TelegramBot;

use App\Models\ScheduledReport;
use App\Models\TelegramAnalyticsReport;

/** @extends FeatureReportArtifactProvider<TelegramAnalyticsReport> */
final readonly class AnalyticsReportArtifactProvider extends FeatureReportArtifactProvider
{
    protected const TARGET_PREFIX = '@';

    public function key(): string
    {
        return 'analytics_report';
    }

    protected function model(): string
    {
        return TelegramAnalyticsReport::class;
    }

    protected function feature(): string
    {
        return 'telegram.analytics';
    }

    protected function filenamePrefix(): string
    {
        return 'telegram-analytics';
    }

    protected function view(ScheduledReport $report): string
    {
        return 'reports.telegram.analytics';
    }

    protected function viewData(ScheduledReport $report): array
    {
        $data = $report->data;
        $previousReport = $data['previousReport'] ?? null;
        unset($data['previousReport']);

        return [...parent::viewData($report), 'report' => $data, 'previousReport' => $previousReport];
    }
}
