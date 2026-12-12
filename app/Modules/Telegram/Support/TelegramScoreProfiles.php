<?php

declare(strict_types=1);

namespace App\Modules\Telegram\Support;

final readonly class TelegramScoreProfiles
{
    public const DEFAULT_PRIORITY = 'balanced';

    public const DEFAULTS = [
        self::DEFAULT_PRIORITY => ['views' => 1.0, 'forwards' => 5.0, 'replies' => 8.0, 'reactions' => 2.0, 'gifts' => 10.0],
        'reach' => ['views' => 3.0, 'forwards' => 4.0, 'replies' => 2.0, 'reactions' => 1.0, 'gifts' => 2.0],
        'discussion' => ['views' => 1.0, 'forwards' => 3.0, 'replies' => 12.0, 'reactions' => 2.0, 'gifts' => 3.0],
        'virality' => ['views' => 1.0, 'forwards' => 10.0, 'replies' => 6.0, 'reactions' => 3.0, 'gifts' => 5.0],
    ];

    /** @var array<string, array{views: float, forwards: float, replies: float, reactions: float, gifts: float}> */
    public array $profiles;

    /** @param array<array-key, mixed> $overrides */
    public function __construct(array $overrides)
    {
        $profiles = self::DEFAULTS;
        foreach ($overrides as $name => $values) {
            if (! is_string($name) || ! preg_match('/^[a-z][a-z0-9_-]*$/D', $name) || ! is_array($values)) {
                continue;
            }

            $weights = $profiles[$name] ?? self::DEFAULTS[self::DEFAULT_PRIORITY];
            foreach ($weights as $metric => $default) {
                $value = $values[$metric] ?? null;
                if (is_numeric($value) && is_finite((float) $value)) {
                    $weights[$metric] = (float) $value;
                }
            }
            $profiles[$name] = $weights;
        }

        $this->profiles = $profiles;
    }
}
