<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\SiteIntel\Application\Contracts\DomainLiteDnsResolverInterface;
use App\Modules\SiteIntel\Application\Contracts\DomainLiteWhoisClientInterface;
use App\Modules\SiteIntel\Application\Contracts\SiteHealthServiceInterface;
use App\Modules\SiteIntel\Application\Services\SiteIntelAnalyticsService;
use App\Modules\SiteIntel\DTO\Result\SiteHealthResultDTO;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SiteIntelExpiryTest extends TestCase
{
    public static function expiryDates(): array
    {
        return [
            'expired half a day ago' => ['2026-09-07T00:00:00Z', -1],
            'now' => ['2026-09-07T12:00:00Z', 0],
            'half a day left' => ['2026-09-08T00:00:00Z', 0],
            'one and a half days left' => ['2026-09-09T00:00:00Z', 1],
            'unknown' => [null, null],
        ];
    }

    #[DataProvider('expiryDates')]
    public function test_domain_timing_and_overview_share_one_expiry_value(?string $expiry, ?int $expected): void
    {
        $this->mock(SiteHealthServiceInterface::class)->shouldReceive('check')->once()
            ->andReturn(new SiteHealthResultDTO([]));
        $this->mock(DomainLiteDnsResolverInterface::class)->shouldReceive('resolve')->once()->andReturn([]);
        $this->mock(DomainLiteWhoisClientInterface::class)->shouldReceive('query')->twice()
            ->andReturn('refer: whois.example.test', $expiry === null ? null : 'Registry Expiry Date: '.$expiry);

        $report = Carbon::withTestNow('2026-09-07T12:00:00Z', fn () => app(SiteIntelAnalyticsService::class)
            ->analyze('https://example.test', 'example.test')->toArray());

        $this->assertSame($expected, $report['domainLite']['whois']['timing']['daysToExpiry']);
        $this->assertSame($expected, $report['overview']['daysToDomainExpiry']);
    }
}
