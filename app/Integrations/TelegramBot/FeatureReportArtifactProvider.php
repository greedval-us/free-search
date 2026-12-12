<?php

namespace App\Integrations\TelegramBot;

use App\Models\ScheduledAnalyticsReport;
use App\Models\ScheduledReport;
use App\Models\User;
use App\Modules\TelegramBot\Infrastructure\Artifacts\TemporaryDocuments;
use App\Modules\TelegramBot\Support\BotConfig;
use App\Services\Access\Contracts\FeatureAccessServiceInterface;
use App\Support\Reports\ReportsConfig;
use App\Support\Reports\SavedReportRenderer;

/**
 * @template TReport of ScheduledAnalyticsReport
 *
 * @extends SavedReportArtifactProvider<TReport>
 */
abstract readonly class FeatureReportArtifactProvider extends SavedReportArtifactProvider
{
    protected const TARGET_PREFIX = '';

    abstract protected function feature(): string;

    public function __construct(
        BotConfig $config,
        TemporaryDocuments $files,
        SavedReportRenderer $renderer,
        ReportsConfig $reportsConfig,
        private FeatureAccessServiceInterface $access,
    ) {
        parent::__construct($config, $files, $renderer, $reportsConfig);
    }

    final protected function listingColumns(): array
    {
        $model = $this->model();

        return ['id', 'schedule_id', (new $model)->targetColumn(), 'date_from', 'date_to'];
    }

    final protected function label(ScheduledReport $report): string
    {
        $timezone = $this->timezone($report);

        return static::TARGET_PREFIX.$report->target().' / '
            .$report->date_from->setTimezone($timezone)->format('d.m')
            .'–'.$report->date_to->setTimezone($timezone)->format('d.m.Y');
    }

    final protected function moduleAllows(User $user): bool
    {
        return $this->access->inspect($user, $this->feature(), false)->allowed;
    }
}
