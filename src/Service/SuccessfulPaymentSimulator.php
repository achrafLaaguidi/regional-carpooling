<?php

declare(strict_types=1);

namespace App\Service;

final class SuccessfulPaymentSimulator implements PaymentSimulator
{
    public function approve(int $amountCents): bool
    {
        return true;
    }
}
