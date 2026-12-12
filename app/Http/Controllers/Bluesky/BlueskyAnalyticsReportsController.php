<?php

namespace App\Http\Controllers\Bluesky;

use App\Http\Controllers\SocialAnalyticsReportsController;
use App\Http\Requests\Bluesky\BlueskyAnalyticsReportScheduleRequest;
use App\Integrations\TelegramBot\ReportDeliveryStatus;
use App\Modules\Bluesky\Analytics\Reports\AnalyticsReportScheduleService;
use Illuminate\Http\JsonResponse;

final class BlueskyAnalyticsReportsController extends SocialAnalyticsReportsController
{
    public function __construct(AnalyticsReportScheduleService $schedules, ReportDeliveryStatus $deliveryStatus)
    {
        parent::__construct($schedules, $deliveryStatus);
    }

    public function store(BlueskyAnalyticsReportScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->create($request->user(), $request->scheduleData());

        return $this->jsonData($this->schedulePayload($schedule), 201);
    }

    public function change(BlueskyAnalyticsReportScheduleRequest $request, int $schedule): JsonResponse
    {
        $this->schedules->change($request->user(), $schedule, $request->validated('action'));

        return $this->jsonOk();
    }
}
