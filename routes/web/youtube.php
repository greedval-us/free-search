<?php

use App\Http\Controllers\YouTube\YouTubeAnalyticsController;
use App\Http\Controllers\YouTube\YouTubeAnalyticsReportsController;
use App\Http\Controllers\YouTube\YouTubeParserController;
use App\Http\Controllers\YouTube\YouTubeSearchController;
use App\Modules\YouTube\Support\YouTubeModuleConfig;
use App\Support\Http\RouteThrottle;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('youtube', static fn (YouTubeModuleConfig $config) => Inertia::render('YouTube', [
    'searchLimits' => [
        'default' => $config->searchLimitDefault(),
        'max' => $config->searchLimitMax(),
        'commentsDefault' => $config->parserCommentsLimitDefault(),
    ],
    'analyticsLimits' => [
        'periodDays' => $config->analyticsPeriodDays(),
        'defaultPeriodDays' => $config->analyticsDefaultPeriodDays(),
        'customRangeMaxDays' => $config->analyticsCustomRangeMaxDays(),
    ],
]))->middleware('feature.access')->name('youtube');

Route::prefix('youtube')->name('youtube.')->group(function (): void {
    Route::prefix('search')->name('search.')->group(function (): void {
        Route::get('videos', [YouTubeSearchController::class, 'videos'])
            ->middleware(RouteThrottle::STANDARD_SEARCH)
            ->name('videos');
        Route::get('comments-preview', [YouTubeParserController::class, 'commentsPreview'])
            ->middleware(['feature.access', RouteThrottle::STANDARD_SEARCH])
            ->name('comments-preview');
    });

    Route::prefix('analytics')->name('analytics.')->group(function (): void {
        Route::prefix('reports')->name('reports.')->middleware('feature.access')->group(function (): void {
            Route::get('/', [YouTubeAnalyticsReportsController::class, 'index'])->middleware(RouteThrottle::PARSER_STATUS)->name('index');
            Route::post('schedules', [YouTubeAnalyticsReportsController::class, 'store'])->middleware(RouteThrottle::PARSER_CONTROL)->name('store');
            Route::patch('schedules/{schedule}', [YouTubeAnalyticsReportsController::class, 'change'])->whereNumber('schedule')->middleware(RouteThrottle::PARSER_CONTROL)->name('change');
            Route::post('schedules/{schedule}/run', [YouTubeAnalyticsReportsController::class, 'runNow'])->whereNumber('schedule')->middleware(RouteThrottle::PARSER_START)->name('run');
            Route::delete('schedules/{schedule}', [YouTubeAnalyticsReportsController::class, 'destroy'])->whereNumber('schedule')->middleware(RouteThrottle::PARSER_CONTROL)->name('destroy');
            Route::get('{report}/view', [YouTubeAnalyticsReportsController::class, 'view'])->whereNumber('report')->middleware(RouteThrottle::ANALYTICS_REPORT)->name('view');
            Route::get('{report}/download/{format}', [YouTubeAnalyticsReportsController::class, 'download'])->whereNumber('report')->whereIn('format', ['html', 'json'])->middleware(RouteThrottle::PARSER_DOWNLOAD)->name('download');
        });
        Route::get('summary', [YouTubeAnalyticsController::class, 'summary'])
            ->middleware(['feature.access', RouteThrottle::ANALYTICS_SUMMARY])
            ->name('summary');
        Route::get('report', [YouTubeAnalyticsController::class, 'report'])
            ->middleware(['feature.access', RouteThrottle::ANALYTICS_REPORT])
            ->name('report');
    });

    Route::prefix('parser')->name('parser.')->group(function (): void {
        Route::get('comments', [YouTubeParserController::class, 'comments'])
            ->middleware(['feature.access', RouteThrottle::STANDARD_SEARCH])
            ->name('comments');
        Route::post('start', [YouTubeParserController::class, 'start'])
            ->middleware(['feature.access', RouteThrottle::PARSER_START])
            ->name('start');
        Route::get('status/{runId}', [YouTubeParserController::class, 'status'])
            ->middleware(['feature.access', RouteThrottle::PARSER_STATUS])
            ->name('status');
        Route::post('stop/{runId}', [YouTubeParserController::class, 'stop'])
            ->middleware(['feature.access', RouteThrottle::PARSER_CONTROL])
            ->name('stop');
        Route::get('history', [YouTubeParserController::class, 'history'])
            ->middleware(['feature.access', RouteThrottle::PARSER_CONTROL])
            ->name('history');
        Route::get('download-excel/{runId}', [YouTubeParserController::class, 'downloadExcel'])
            ->middleware(['feature.access', RouteThrottle::PARSER_DOWNLOAD])
            ->name('download-excel');
        Route::get('download-json/{runId}', [YouTubeParserController::class, 'downloadJson'])
            ->middleware(['feature.access', RouteThrottle::PARSER_DOWNLOAD])
            ->name('download-json');
    });
});
