<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Responses\ScheduledReportHistory;
use App\Models\NewsMediaScheduledReport;
use App\Models\SiteIntelScheduledReport;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

final class ScheduledReportHistoryTest extends TestCase
{
    public function test_site_history_keeps_the_pagination_and_translates_only_its_public_errors(): void
    {
        $report = (new SiteIntelScheduledReport)->setRawAttributes([
            'id' => 4,
            'schedule_id' => 7,
            'scheduled_for' => '2026-01-01 12:00:00',
            'status' => SiteIntelScheduledReport::FAILED,
            'report_type' => 'analytics',
            'target_url' => 'https://example.org',
            'error_code' => 'invalid_target',
        ])->setRelation('schedule', null);
        $other = clone $report;
        $other->error_code = 'invalid_queries';

        $page = ScheduledReportHistory::siteIntel(new LengthAwarePaginator([$report, $other], 5, 2, 2));

        $this->assertSame(2, $page['currentPage']);
        $this->assertSame(3, $page['lastPage']);
        $this->assertSame(5, $page['total']);
        $this->assertSame(2, $page['perPage']);
        $this->assertNull($page['data'][0]['scheduleName']);
        $this->assertSame('https://example.org', $page['data'][0]['targetUrl']);
        $this->assertSame('analytics', $page['data'][0]['reportType']);
        $this->assertSame(__('site_intel_reports.errors.invalid_target'), $page['data'][0]['errorMessage']);
        $this->assertSame('invalid_queries', $page['data'][1]['errorCode']);
        $this->assertSame(__('site_intel_reports.errors.generation_failed'), $page['data'][1]['errorMessage']);
    }

    public function test_news_history_keeps_the_query_and_omits_an_error_message_for_success(): void
    {
        $report = (new NewsMediaScheduledReport)->setRawAttributes([
            'id' => 5,
            'schedule_id' => 3,
            'scheduled_for' => '2026-01-01 12:00:00',
            'status' => NewsMediaScheduledReport::COMPLETED,
            'query' => 'Laravel',
            'error_code' => null,
        ])->setRelation('schedule', null);

        $page = ScheduledReportHistory::newsMedia(new LengthAwarePaginator([$report], 1, 20, 1));

        $this->assertSame('Laravel', $page['data'][0]['query']);
        $this->assertNull($page['data'][0]['errorMessage']);
        $this->assertArrayNotHasKey('targetUrl', $page['data'][0]);
    }
}
