<?php

declare(strict_types=1);

namespace App\Domain;

final class Money
{
    public const MAX_CENTS = 100_000_000;

    public static function ensureValid(int $cents): void
    {
        if ($cents < 0 || $cents > self::MAX_CENTS) {
            throw new \InvalidArgumentException('Amount is outside the supported range in MAD cents.');
        }
    }

    public static function total(int $unitCents, int $quantity): int
    {
        self::ensureValid($unitCents);
        if ($quantity < 1 || $quantity > 2_147_483_647 || $unitCents > intdiv(self::MAX_CENTS, $quantity)) {
            throw new \InvalidArgumentException('Invalid quantity or booking total exceeds the limit.');
        }

        return $unitCents * $quantity;
    }
}
