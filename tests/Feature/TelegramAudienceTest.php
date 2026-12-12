<?php

namespace Tests\Feature;

use App\Modules\Telegram\Analytics\TelegramAnalyticsAudienceCalculator;
use App\Modules\Telegram\Support\TelegramConfigFactory;
use Tests\TestCase;

class TelegramAudienceTest extends TestCase
{
    public function test_configured_share_and_top_five_are_distinct_in_the_summary_and_report(): void
    {
        $config = (new TelegramConfigFactory)->make([
            'analytics' => ['audience' => ['top_authors_share_limit' => 3]],
        ], 'UTC');
        $audience = (new TelegramAnalyticsAudienceCalculator($config))->build(
            array_fill(0, 5, ['messages' => 1]), 5, []
        );
        $this->assertSame(100.0, $audience['top5AuthorsShare']);
        $this->assertSame(60.0, $audience['topAuthorsShare']);
        $this->assertSame(3, $audience['topAuthorsLimit']);

        $this->view('reports.telegram.analytics', [
            'report' => ['summary' => ['audience' => $audience]],
            'locale' => 'ru',
            'generatedAt' => '2026-01-01',
        ])->assertSeeInOrder(['Доля сообщений авторов из топ-3', '60%']);
    }

    public function test_legacy_report_keeps_its_value_without_guessing_the_old_limit(): void
    {
        $this->view('reports.telegram.analytics', [
            'report' => ['summary' => ['audience' => ['top5AuthorsShare' => 72]]],
            'locale' => 'en',
            'generatedAt' => '2026-01-01',
        ])->assertSeeInOrder(['Share of messages from top authors', '72%']);
    }
}
