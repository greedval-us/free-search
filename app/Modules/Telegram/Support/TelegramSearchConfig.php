<?php

declare(strict_types=1);

namespace App\Modules\Telegram\Support;

use App\Modules\Telegram\Core\Contracts\TelegramGatewayInterface;

final readonly class TelegramSearchConfig
{
    public const DEFAULTS = [
        'messages_limit_default' => 20,
        'messages_limit_max' => 100,
        'comments_limit_default' => 20,
        'comments_limit_max' => 50,
    ];

    public int $messagesLimitDefault;

    public int $messagesLimitMax;

    public int $commentsLimitDefault;

    public int $commentsLimitMax;

    /** @param array<string, int> $settings */
    public function __construct(array $settings)
    {
        $this->messagesLimitMax = self::pageLimit($settings['messages_limit_max']);
        $this->commentsLimitMax = self::pageLimit($settings['comments_limit_max']);
        $this->messagesLimitDefault = min($this->messagesLimitMax, max(1, $settings['messages_limit_default']));
        $this->commentsLimitDefault = min($this->commentsLimitMax, max(1, $settings['comments_limit_default']));
    }

    private static function pageLimit(int $limit): int
    {
        return min(TelegramGatewayInterface::MAX_MESSAGES_PER_PAGE, max(1, $limit));
    }
}
