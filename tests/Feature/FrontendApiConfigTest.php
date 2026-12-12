<?php

namespace Tests\Feature;

use App\Support\Http\FrontendApiConfig;
use Tests\TestCase;

final class FrontendApiConfigTest extends TestCase
{
    public function test_frontend_disables_retries_for_charged_operations_only(): void
    {
        $paths = FrontendApiConfig::make()['quotaPaths'];
        foreach (['bluesky', 'mastodon', 'telegram', 'youtube'] as $module) {
            $this->assertContains("/{$module}/analytics/summary", $paths);
            $this->assertContains("/{$module}/parser/start", $paths);
            $this->assertNotContains("/{$module}/parser/status/", $paths);
        }
        $this->assertContains('/youtube/parser/comments', $paths);
        $this->assertContains('/site-intel/seo-audit', $paths);
        $this->assertContains('/site-intel/analytics', $paths);
        $this->assertNotContains('/site-intel/site-health', $paths);

        config(['access.protected_routes' => [
            'telegram.parser.status' => ['counts' => true],
            'site-intel.analytics' => ['counts' => false],
        ]]);
        $this->assertSame(['/telegram/parser/status/'], FrontendApiConfig::make()['quotaPaths']);
    }
}
