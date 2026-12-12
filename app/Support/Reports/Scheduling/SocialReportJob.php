<?php

namespace App\Support\Reports\Scheduling;

use Illuminate\Foundation\Queue\Queueable;

// Laravel restores readonly fields in the concrete job scope, including jobs queued before deploy.
trait SocialReportJob
{
    use Queueable;

    // Persisted attempts and leases allow scheduler recovery after worker crashes.
    public int $tries = 1;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $reportId, public readonly string $token)
    {
        $config = static::CONFIG;
        $this->timeout = $config::timeout();
        $this->onConnection(config($config::group().'.queue.connection'));
        $this->onQueue(config($config::group().'.queue.name'));
    }
}
