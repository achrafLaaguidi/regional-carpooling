<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class PortionPrice
{
    public const CURRENCY = 'MAD';

    public int $totalPriceCents;

    public function __construct(public int $unitPriceCents, public int $seatQuantity)
    {
        $this->totalPriceCents = Money::total($unitPriceCents, $seatQuantity);
    }
}
