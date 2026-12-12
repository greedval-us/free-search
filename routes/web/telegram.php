<?php

use App\Http\Controllers\Telegram\TelegramAnalyticsController;
use App\Http\Controllers\Telegram\TelegramAnalyticsReportsController;
use App\Http\Controllers\Telegram\TelegramParserController;
use App\Http\Controllers\Telegram\TelegramSearchController;
use App\Http\Controllers\Telegram\TelegramTrackingController;
use App\Modules\Telegram\Support\TelegramConfig;
use App\Modules\Telegram\Support\TelegramScoreProfiles;
use App\Support\Http\RouteThrottle;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('telegram', static fn (TelegramConfig $config) => Inertia::render('Telegram', [
    'searchLimits' => [
        'default' => $config->searchMessagesLimitDefault(),
        'max' => $config->searchMessagesLimitMax(),
        'commentsDefault' => $config->searchCommentsLimitDefault(),
        'commentsMax' => $config->searchCommentsLimitMax(),
    ],
    'analyticsLimits' => [
        'periodDays' => $config->analyticsPeriodDays(),
        'minPeriodDays' => $config->analyticsPeriodMinDays(),
        'maxPeriodDays' => $config->analyticsPeriodMaxDays(),
        'defaultPeriodDays' => $config->analyticsPeriodMaxDays(),
        'scorePriorities' => $config->analyticsScorePriorities(),
        'defaultScorePriority' => TelegramScoreProfiles::DEFAULT_PRIORITY,
    ],
    'customRangeMaxDays' => [
        'parser' => $config->parserCustomRangeMaxDays(),
        'analytics' => $config->analyticsCustomRangeMaxDays(),
    ],
]))->middleware('feature.access')->name('telegram');

Route::prefix('telegram')->name('telegram.')->group(function (): void {
    Route::prefix('tracking')->name('tracking.')->group(function (): void {
        Route::get('/', [TelegramTrackingController::class, 'index'])->middleware(RouteThrottle::PARSER_STATUS)->name('index');
        Route::post('validate', [TelegramTrackingController::class, 'validateGroups'])->middleware(RouteThrottle::TELEGRAM_TRACKING_VALIDATION)->name('validate');
        Route::post('/', [TelegramTrackingController::class, 'store'])->middleware(RouteThrottle::TELEGRAM_TRACKING_VALIDATION)->name('store');
        Route::get('operations/{operation}', [TelegramTrackingController::class, 'status'])
            ->whereUuid('operation')
            ->middleware(RouteThrottle::PARSER_STATUS.',tracking-poll')
            ->name('status');
        Route::patch('{tracking}', [TelegramTrackingController::class, 'change'])->whereNumber('tracking')->middleware(RouteThrottle::PARSER_CONTROL)->name('change');
        Route::get('{tracking}/messages', [TelegramTrackingController::class, 'messages'])->whereNumber('tracking')->middleware(RouteThrottle::PARSER_STATUS)->name('messages');
        Route::get('{tracking}/export/{format}', [TelegramTrackingController::class, 'download'])->whereNumber('tracking')->whereIn('format', ['xlsx', 'json'])->middleware(RouteThrottle::PARSER_DOWNLOAD)->name('download');
    });

    Route::prefix('search')->name('search.')->group(function (): void {
        Route::get('messages', [TelegramSearchController::class, 'messages'])
            ->middleware(RouteThrottle::TELEGRAM_SEARCH)
            ->name('messages');
        Route::get('comments', [TelegramSearchController::class, 'comments'])
            ->middleware(RouteThrottle::TELEGRAM_SEARCH)
            ->name('comments');
    });

    Route::get('media/{chatUsername}/{messageId}', [TelegramSearchController::class, 'media'])
        ->middleware(RouteThrottle::TELEGRAM_MEDIA)
        ->name('media');

    Route::prefix('analytics')->name('analytics.')->group(function (): void {
        Route::prefix('reports')->name('reports.')->middleware('feature.access')->group(function (): void {
            Route::get('/', [TelegramAnalyticsReportsController::class, 'index'])->middleware(RouteThrottle::PARSER_STATUS)->name('index');
            Route::post('schedules', [TelegramAnalyticsReportsController::class, 'store'])->middleware(RouteThrottle::PARSER_CONTROL)->name('store');
            Route::patch('schedules/{schedule}', [TelegramAnalyticsReportsController::class, 'change'])->whereNumber('schedule')->middleware(RouteThrottle::PARSER_CONTROL)->name('change');
            Route::post('schedules/{schedule}/run', [TelegramAnalyticsReportsController::class, 'runNow'])->whereNumber('schedule')->middleware(RouteThrottle::PARSER_START)->name('run');
            Route::delete('schedules/{schedule}', [TelegramAnalyticsReportsController::class, 'destroy'])->whereNumber('schedule')->middleware(RouteThrottle::PARSER_CONTROL)->name('destroy');
            Route::get('{report}/view', [TelegramAnalyticsReportsController::class, 'view'])->whereNumber('report')->middleware(RouteThrottle::ANALYTICS_REPORT)->name('view');
            Route::get('{report}/download/{format}', [TelegramAnalyticsReportsController::class, 'download'])->whereNumber('report')->whereIn('format', ['html', 'json'])->middleware(RouteThrottle::PARSER_DOWNLOAD)->name('download');
        });
        Route::get('summary', [TelegramAnalyticsController::class, 'summary'])
            ->middleware(['feature.access', RouteThrottle::ANALYTICS_SUMMARY])
            ->name('summary');
        Route::get('report', [TelegramAnalyticsController::class, 'report'])
            ->middleware(['feature.access', RouteThrottle::ANALYTICS_REPORT])
            ->name('report');
    });

    Route::prefix('parser')->name('parser.')->group(function (): void {
        Route::post('start', [TelegramParserController::class, 'start'])
            ->middleware(['feature.access', RouteThrottle::PARSER_START])
            ->name('start');
        Route::get('status/{runId}', [TelegramParserController::class, 'status'])
            ->middleware(['feature.access', RouteThrottle::PARSER_STATUS])
            ->name('status');
        Route::get('history', [TelegramParserController::class, 'history'])
            ->middleware(['feature.access', RouteThrottle::PARSER_CONTROL])
            ->name('history');
        Route::post('stop/{runId}', [TelegramParserController::class, 'stop'])
            ->middleware(['feature.access', RouteThrottle::PARSER_CONTROL])
            ->name('stop');
        Route::get('download-excel/{runId}', [TelegramParserController::class, 'downloadExcel'])
            ->middleware(['feature.access', RouteThrottle::PARSER_DOWNLOAD])
            ->name('download-excel');
        Route::get('download-json/{runId}', [TelegramParserController::class, 'downloadJson'])
            ->middleware(['feature.access', RouteThrottle::PARSER_DOWNLOAD])
            ->name('download-json');
    });
});
