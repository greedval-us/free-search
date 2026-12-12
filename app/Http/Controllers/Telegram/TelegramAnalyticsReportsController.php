<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\SocialAnalyticsReportsController;
use App\Http\Requests\Telegram\TelegramAnalyticsReportScheduleRequest;
use App\Integrations\TelegramBot\ReportDeliveryStatus;
use App\Modules\Telegram\Analytics\Reports\AnalyticsReportScheduleService;
use Illuminate\Http\JsonResponse;

final class TelegramAnalyticsReportsController extends SocialAnalyticsReportsController
{
    public function __construct(AnalyticsReportScheduleService $schedules, ReportDeliveryStatus $deliveryStatus)
    {
        parent::__construct($schedules, $deliveryStatus);
    }

    public function store(TelegramAnalyticsReportScheduleRequest $request): JsonResponse
    {
        $schedule = $this->schedules->create($request->user(), $request->scheduleData());

        return $this->jsonData($this->schedulePayload($schedule), 201);
    }

    public function change(TelegramAnalyticsReportScheduleRequest $request, int $schedule): JsonResponse
    {
        $this->schedules->change($request->user(), $schedule, $request->validated('action'));

        return $this->jsonOk();
    }
}
