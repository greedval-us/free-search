<?php

namespace App\Support\Reports\Scheduling;

interface SocialReportWorker
{
    public function announce(int $reportId): void;

    public function fail(int $reportId, string $token, string $reason): void;
}
