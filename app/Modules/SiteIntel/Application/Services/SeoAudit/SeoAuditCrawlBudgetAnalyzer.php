<?php

namespace App\Modules\SiteIntel\Application\Services\SeoAudit;

use Carbon\CarbonImmutable;
use DateTimeImmutable;

final class SeoAuditCrawlBudgetAnalyzer
{
    private const PERIOD_DAYS = 7;

    private const TOP_BOT_AGENTS_LIMIT = 5;

    private const KNOWN_BOT_AGENTS = ['googlebot', 'bingbot', 'yandexbot', 'baiduspider', 'duckduckbot'];

    // Only a vhost-prefixed combined log identifies the site. URLs and referrers can name unrelated hosts.
    private const VHOST_COMBINED = '~^(?<host>[\w.-]+)(?::\d+)?\s+\S+\s+\S+\s+\S+\s+\[(?<date>[\dA-Za-z:/ +-]{26})\]\s+"[^"]+"\s+(?<status>[2-5])\d{2}\s+\S+\s+"[^"]*"\s+"(?<agent>[^"]*)"\s*$~';

    public function __construct(private readonly ?string $accessLogPath = null) {}

    /** @return array<string, mixed> */
    public function analyze(string $host): array
    {
        $result = [
            'periodDays' => self::PERIOD_DAYS,
            'host' => $host,
            'source' => 'unavailable',
            'botHits' => 0,
            'statusBuckets' => ['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0],
            'topBotAgents' => [],
        ];
        $path = $this->accessLogPath ?? storage_path('logs/access.log');
        if ($host === '' || ! is_file($path) || ($stream = @fopen($path, 'rb')) === false) {
            return $result;
        }

        $now = CarbonImmutable::now();
        $from = $now->subDays(self::PERIOD_DAYS);
        $agents = [];
        try {
            while (($line = fgets($stream)) !== false) {
                if (strncasecmp($line, $host, strlen($host)) !== 0
                    || preg_match(self::VHOST_COMBINED, $line, $fields) !== 1
                    || strcasecmp($fields['host'], $host) !== 0) {
                    continue;
                }

                $date = DateTimeImmutable::createFromFormat('!d/M/Y:H:i:s O', $fields['date']);
                if ($date === false || $date->format('d/M/Y:H:i:s O') !== $fields['date'] || $date < $from || $date > $now) {
                    continue;
                }

                $result['source'] = 'access_log';
                $agent = $this->botAgent(strtolower($fields['agent']));
                if ($agent === null) {
                    continue;
                }

                $result['botHits']++;
                $result['statusBuckets'][$fields['status'].'xx']++;
                $agents[$agent] = ($agents[$agent] ?? 0) + 1;
            }
        } finally {
            fclose($stream);
        }

        arsort($agents);
        foreach (array_slice($agents, 0, self::TOP_BOT_AGENTS_LIMIT, true) as $agent => $count) {
            $result['topBotAgents'][] = ['agent' => $agent, 'count' => $count];
        }

        return $result;
    }

    /** @param array<string, mixed> $budget */
    public static function hasData(array $budget): bool
    {
        return ($budget['source'] ?? null) === 'access_log';
    }

    private function botAgent(string $agent): ?string
    {
        foreach (self::KNOWN_BOT_AGENTS as $known) {
            if (str_contains($agent, $known)) {
                return $known;
            }
        }

        return preg_match('/crawler|spider|bot/', $agent) ? 'other-bot' : null;
    }
}
