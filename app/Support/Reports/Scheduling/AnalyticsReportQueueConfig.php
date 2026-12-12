<?php

namespace App\Support\Reports\Scheduling;

interface AnalyticsReportQueueConfig
{
    public function ensureQueue(): void;

    public function integer(string $key): int;
}
