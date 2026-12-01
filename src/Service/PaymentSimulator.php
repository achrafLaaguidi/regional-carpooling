<?php

declare(strict_types=1);

namespace App\Service;

interface PaymentSimulator
{
    public function approve(int $amountCents): bool;
}
