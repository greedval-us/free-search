<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\NewsMediaScheduledReport;
use App\Models\ScheduledAnalyticsReport;
use App\Models\ScheduledReport;
use App\Models\SiteIntelScheduledReport;
use Closure;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class ScheduledReportHistory
{
    private const COMMON_ERRORS = [
        'account_unavailable', 'disabled', 'generation_failed', 'attempts_exhausted',
    ];

    /** @param LengthAwarePaginator<int, ScheduledAnalyticsReport> $reports */
    public static function analytics(LengthAwarePaginator $reports, string $configGroup): array
    {
        return self::page(
            $reports,
            $configGroup,
            ['access_denied', 'collection_limit', 'pagination_stalled'],
            static function (ScheduledAnalyticsReport $report) use ($configGroup): array {
                $target = $report->targetColumn();
                $timezone = $report->schedule->timezone ?? (string) config($configGroup.'.timezone', 'Europe/Moscow');

                return [
                    Str::camel($target) => $report->getAttribute($target),
                    'dateFrom' => $report->date_from->setTimezone($timezone)->toIso8601String(),
                    'dateTo' => $report->date_to->setTimezone($timezone)->toIso8601String(),
                ];
            },
        );
    }

    /** @param LengthAwarePaginator<int, SiteIntelScheduledReport> $reports */
    public static function siteIntel(LengthAwarePaginator $reports): array
    {
        return self::page(
            $reports,
            'site_intel_reports',
            ['access_denied', 'invalid_target'],
            static fn (SiteIntelScheduledReport $report): array => [
                'targetUrl' => $report->target_url,
                'reportType' => $report->report_type,
            ],
        );
    }

    /** @param LengthAwarePaginator<int, NewsMediaScheduledReport> $reports */
    public static function newsMedia(LengthAwarePaginator $reports): array
    {
        return self::page(
            $reports,
            'news_media_reports',
            ['invalid_options', 'invalid_queries'],
            static fn (NewsMediaScheduledReport $report): array => ['query' => $report->query],
        );
    }

    /**
     * @template T of ScheduledReport
     *
     * @param  LengthAwarePaginator<int, T>  $reports
     * @param  list<string>  $moduleErrors
     * @param  Closure(T): array<string, mixed>  $fields
     */
    private static function page(LengthAwarePaginator $reports, string $group, array $moduleErrors, Closure $fields): array
    {
        $publicErrors = [...self::COMMON_ERRORS, ...$moduleErrors];
        $rows = $reports->getCollection()->map(static function (ScheduledReport $report) use ($group, $publicErrors, $fields): array {
            $reason = in_array($report->error_code, $publicErrors, true) ? $report->error_code : 'generation_failed';

            return [
                'id' => $report->id,
                'scheduleId' => $report->schedule_id,
                'scheduleName' => $report->schedule?->name,
                ...$fields($report),
                'scheduledFor' => $report->scheduled_for->toIso8601String(),
                'status' => $report->status,
                'errorCode' => $report->error_code,
                'errorMessage' => $report->error_code === null ? null : __($group.'.errors.'.$reason),
                'completedAt' => $report->completed_at?->toIso8601String(),
            ];
        });

        return [
            'data' => $rows,
            'currentPage' => $reports->currentPage(),
            'lastPage' => $reports->lastPage(),
            'total' => $reports->total(),
            'perPage' => $reports->perPage(),
        ];
    }
}
