<?php

namespace App\Modules\ParserSupport;

use LogicException;

final class ParserRunQueueConfigurationGuard
{
    public function __construct(
        private readonly ParserRunConfig $config,
    ) {}

    public function ensureSafe(): void
    {
        if (! $this->config->queueEnabled()) {
            return;
        }

        $connection = (string) config('queue.default', 'database');
        $driver = (string) config("queue.connections.{$connection}.driver", '');

        if ($driver === 'sqs') {
            // SQS visibility is managed on the queue itself.
            return;
        }
        if (! in_array($driver, ['redis', 'database', 'beanstalkd'], true)) {
            throw new LogicException('Background parser runs require a durable asynchronous queue. Configure the queue or set PARSER_RUN_QUEUE_ENABLED=false.');
        }

        $retryAfter = (int) config("queue.connections.{$connection}.retry_after", 0);

        if ($retryAfter > ParserRunConfig::JOB_TIMEOUT_SECONDS) {
            return;
        }

        throw new LogicException(sprintf(
            'Queue connection %s retry_after (%d) must be greater than parser job timeout (%d).',
            $connection,
            $retryAfter,
            ParserRunConfig::JOB_TIMEOUT_SECONDS,
        ));
    }
}
