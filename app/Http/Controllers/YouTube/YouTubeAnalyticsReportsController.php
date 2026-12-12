<?php

namespace App\Http\Controllers\YouTube;

use App\Http\Controllers\SocialAnalyticsReportsController;
use App\Http\Requests\YouTube\YouTubeAnalyticsReportScheduleRequest;
use App\Integrations\TelegramBot\ReportDeliveryStatus;
use App\Modules\YouTube\Analytics\Reports\AnalyticsReportScheduleService;
use Illuminate\Http\JsonResponse;

final class YouTubeAnalyticsReportsController extends SocialAnalyticsReportsController
{
    public function __construct(AnalyticsReportScheduleService $schedules, ReportDeliveryStatus $deliveryStatus)
    {
        parent::__construct($schedules, $deliveryStatus);
    }

    public function store(YouTubeAnalyticsReportScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->create($request->user(), $request->scheduleData());

        return $this->jsonData($this->schedulePayload($schedule), 201);
    }

    public function change(YouTubeAnalyticsReportScheduleRequest $request, int $schedule): JsonResponse
    {
        $this->schedules->change($request->user(), $schedule, $request->validated('action'));

        return $this->jsonOk();
    }
}
