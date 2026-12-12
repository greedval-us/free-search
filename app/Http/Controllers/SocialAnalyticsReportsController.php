<?php

namespace App\Http\Controllers;

use App\Http\Responses\ScheduledAnalyticsReportHistory;
use App\Integrations\TelegramBot\ReportDeliveryStatus;
use App\Models\ScheduledAnalyticsReport;
use App\Models\SocialAnalyticsSchedule;
use App\Support\Http\DocumentResponseHeaders;
use App\Support\Reports\Scheduling\SocialReportConfig;
use App\Support\Reports\Scheduling\SocialReportScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

abstract class SocialAnalyticsReportsController extends Controller
{
    private readonly SocialReportConfig $config;

    public function __construct(protected readonly SocialReportScheduleService $schedules, private readonly ReportDeliveryStatus $deliveryStatus)
    {
        $this->config = $schedules->config;
    }

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $model = $this->config::scheduleModel();
        $reportsModel = $model::reportModel();
        $field = $model::targetsColumn();
        $schedules = $model::query()->forUser($userId)->latest('id')->get();
        $reports = $reportsModel::query()->historyForUser($userId)
            ->paginate($this->config->integer('list_page_size'));

        return $this->jsonData([
            'schedules' => $schedules->map($this->schedulePayload(...)),
            'reports' => ScheduledAnalyticsReportHistory::page($reports, $this->config::group()),
            ...$this->deliveryStatus->forUser($userId),
            'timezone' => $this->config->timezone(),
            'max'.ucfirst($field) => $this->config->integer('max_'.$field),
            'maxSchedules' => $this->config->integer('max_schedules'),
        ]);
    }

    public function runNow(Request $request, int $schedule): JsonResponse
    {
        $this->schedules->runNow($request->user(), $schedule);

        return $this->jsonOk([], 202);
    }

    public function destroy(Request $request, int $schedule): JsonResponse
    {
        $this->schedules->destroy($request->user(), $schedule);

        return $this->jsonOk();
    }

    public function view(Request $request, int $report): View|Response
    {
        return $this->html($request, $this->completedReport($request, $report), false);
    }

    public function download(Request $request, int $report, string $format): View|Response|JsonResponse
    {
        abort_unless(in_array($format, ['html', 'json'], true), 404);
        $saved = $this->completedReport($request, $report);
        if ($format === 'html') {
            return $this->html($request, $saved, true);
        }

        $response = response()->json($saved->data, 200, DocumentResponseHeaders::download(), JSON_UNESCAPED_UNICODE);

        return $response->header('Content-Disposition', $response->headers->makeDisposition('attachment', $this->config::moduleKey().'-analytics-'.$saved->id.'.json'));
    }

    private function completedReport(Request $request, int $id): ScheduledAnalyticsReport
    {
        $model = $this->config::scheduleModel();
        $reports = $model::reportModel();

        return $reports::query()->forUser($request->user()->id)
            ->where('status', ScheduledAnalyticsReport::COMPLETED)->whereNotNull('data')->findOrFail($id);
    }

    private function html(Request $request, ScheduledAnalyticsReport $saved, bool $download): View|Response
    {
        $locale = $request->query('locale', app()->getLocale());

        return $this->localizedHtmlReportResponse(
            locale: in_array($locale, ['ru', 'en'], true) ? $locale : app()->getLocale(),
            view: 'reports.'.$this->config::moduleKey().'.analytics', report: $saved->data,
            extraViewData: [
                'previousReport' => $saved->data['previousReport'] ?? [],
                'generatedAt' => $saved->completed_at?->setTimezone($saved->schedule?->timezone ?? $this->config->timezone())->format($this->reportGeneratedAtFormat()),
            ],
            download: $download, filenamePrefix: $this->config::moduleKey().'-analytics-'.$saved->id,
            filenameTarget: $saved->target(),
        );
    }

    protected function schedulePayload(SocialAnalyticsSchedule $schedule): array
    {
        return [
            'id' => $schedule->id, 'name' => $schedule->name, $schedule::targetsColumn() => $schedule->getAttribute($schedule::targetsColumn()),
            'interval' => $schedule->interval, 'sendTime' => $schedule->send_time, 'timezone' => $schedule->timezone,
            'sendToBot' => $schedule->send_to_bot, 'enabled' => $schedule->enabled,
            'nextRunAt' => $schedule->next_run_at?->toIso8601String(), 'createdAt' => $schedule->created_at?->toIso8601String(),
        ];
    }
}
