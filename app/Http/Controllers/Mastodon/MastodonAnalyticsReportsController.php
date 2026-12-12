<?php

namespace App\Http\Controllers\Mastodon;

use App\Http\Controllers\SocialAnalyticsReportsController;
use App\Http\Requests\Mastodon\MastodonAnalyticsReportScheduleRequest;
use App\Integrations\TelegramBot\ReportDeliveryStatus;
use App\Modules\Mastodon\Analytics\Reports\AnalyticsReportScheduleService;
use Illuminate\Http\JsonResponse;

final class MastodonAnalyticsReportsController extends SocialAnalyticsReportsController
{
    public function __construct(AnalyticsReportScheduleService $schedules, ReportDeliveryStatus $deliveryStatus)
    {
        parent::__construct($schedules, $deliveryStatus);
    }

    public function store(MastodonAnalyticsReportScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->create($request->user(), $request->scheduleData());

        return $this->jsonData($this->schedulePayload($schedule), 201);
    }

    public function change(MastodonAnalyticsReportScheduleRequest $request, int $schedule): JsonResponse
    {
        $this->schedules->change($request->user(), $schedule, $request->validated('action'));

        return $this->jsonOk();
    }
}
