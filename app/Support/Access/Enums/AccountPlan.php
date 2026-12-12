<?php

declare(strict_types=1);

namespace App\Support\Access\Enums;

enum AccountPlan: string
{
    case Free = 'free';
    case Plus = 'plus';
    case Pro = 'pro';

    /** @return list<string> */
    public static function paidValues(): array
    {
        return [self::Plus->value, self::Pro->value];
    }

    public static function fromNullable(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Free;
    }
}
