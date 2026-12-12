<?php

namespace App\Modules\ParserSupport;

final class ParserRunProgress
{
    public const FINISHING = 95;

    public static function towardsFinishing(int $start, int $processed, int $total): int
    {
        if ($total <= 0 || $processed >= $total) {
            return self::FINISHING;
        }

        return $start + intdiv(max(0, $processed) * (self::FINISHING - $start), $total);
    }
}
