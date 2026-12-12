<?php

namespace App\Modules\YouTube\Analytics\Reports\Jobs;

use App\Modules\YouTube\Analytics\Reports\AnalyticsReportConfig;
use App\Modules\YouTube\Analytics\Reports\AnalyticsReportGenerator;
use App\Support\Reports\Scheduling\SocialReportJob;
use Illuminate\Contracts\Queue\ShouldQueue;

final class GenerateAnalyticsReport implements ShouldQueue
{
    use SocialReportJob;

    protected const CONFIG = AnalyticsReportConfig::class;

    public function handle(AnalyticsReportGenerator $generator): void
    {
        $generator->generate($this->reportId, $this->token);
    }
}
