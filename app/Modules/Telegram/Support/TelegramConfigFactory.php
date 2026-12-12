<?php

declare(strict_types=1);

namespace App\Modules\Telegram\Support;

final class TelegramConfigFactory
{
    /** @param array<string, mixed> $config */
    public function make(array $config, string $timezone): TelegramConfig
    {
        $analytics = $config['analytics'] ?? [];
        $parserDays = $config['parser']['custom_range_max_days'] ?? null;

        return new TelegramConfig(
            timezone: trim($timezone) !== '' ? $timezone : 'UTC',
            analytics: new TelegramAnalyticsConfig(self::normalizeNumbers($analytics, TelegramAnalyticsConfig::DEFAULTS)),
            fraud: new TelegramFraudConfig(self::normalizeNumbers($analytics['fraud'] ?? [], TelegramFraudConfig::DEFAULTS)),
            scoring: new TelegramScoreProfiles(is_array($analytics['score_profiles'] ?? null) ? $analytics['score_profiles'] : []),
            search: new TelegramSearchConfig(self::normalizeNumbers($config['search'] ?? [], TelegramSearchConfig::DEFAULTS)),
            parserCustomRangeMaxDays: is_numeric($parserDays) ? max(1, (int) $parserDays) : TelegramConfig::DEFAULT_PARSER_RANGE_DAYS,
        );
    }

    /**
     * Resolve partial numeric overrides once, preserving the integer/float shape.
     *
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private static function normalizeNumbers(mixed $overrides, array $defaults): array
    {
        if (! is_array($overrides)) {
            return $defaults;
        }

        foreach ($defaults as $key => $default) {
            $value = $overrides[$key] ?? null;
            if (is_array($default)) {
                $defaults[$key] = self::normalizeNumbers($value, $default);
            } elseif (is_numeric($value)) {
                $defaults[$key] = is_float($default) ? (float) $value : (int) $value;
            }
        }

        return $defaults;
    }
}
