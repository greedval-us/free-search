<?php

namespace Tests\Unit;

use App\Modules\NewsMediaIntel\Application\Contracts\SearxngSearchClientInterface;
use App\Modules\NewsMediaIntel\Application\Services\Marketing\MarketingSearch;
use App\Modules\NewsMediaIntel\Application\Support\NewsMediaIntelConfig;
use App\Modules\NewsMediaIntel\Application\Support\NewsSearchInputPolicy;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsMarketingLookupDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchOptionsDTO;
use App\Modules\NewsMediaIntel\Domain\DTO\NewsSearchResultDTO;
use Tests\TestCase;

final class NewsMarketingSearchTest extends TestCase
{
    public function test_search_and_coverage_share_defaults_and_limits_even_for_skipped_categories(): void
    {
        config(['osint.news_media_intel.searxng.available_engines' => ['news' => ['bing news'], 'general' => ['google']]]);
        $this->app->instance(NewsMediaIntelConfig::class, NewsMediaIntelConfig::fromArray([
            'searxng' => ['language' => 'fr', 'safe_search' => 2, 'time_range' => 'week'],
        ]));
        $this->mock(SearxngSearchClientInterface::class)->shouldReceive('search')->once()
            ->withArgs(function (string $query, NewsSearchOptionsDTO $options): bool {
                $this->assertSame('keyword', $query);
                $this->assertSame(['news'], $options->categories);
                $this->assertSame('fr', $options->language);
                $this->assertSame(0, $options->safeSearch);
                $this->assertSame('', $options->timeRange);
                $this->assertSame(NewsSearchInputPolicy::MAX_PAGES, $options->maxPages);

                return true;
            })->andReturn(new NewsSearchResultDTO([], []));

        $options = new NewsSearchOptionsDTO(timeRange: '', safeSearch: 0, engines: ['bing news'], maxPages: 500);
        $sample = app(MarketingSearch::class)->collect(new NewsMarketingLookupDTO(' keyword ', $options));

        $this->assertTrue($sample['coverage']['partial']);
        $this->assertSame('no_selected_engines', $sample['coverage']['general']['stopReason']);
        $this->assertSame(NewsSearchInputPolicy::MAX_PAGES, $sample['coverage']['general']['maxPages']);
        $this->assertSame(NewsSearchInputPolicy::MAX_PAGES, $sample['options']['maxPages']);
    }

    public function test_invalid_configured_time_range_uses_the_unfiltered_default(): void
    {
        $config = NewsMediaIntelConfig::fromArray(['searxng' => ['time_range' => 'unsupported']]);

        $this->assertSame('', $config->withSearchDefaults(new NewsSearchOptionsDTO)->timeRange);
    }
}
