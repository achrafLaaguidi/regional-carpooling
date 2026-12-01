<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\{PortionPrice, TripPortion};
use App\Enum\BusinessError;
use App\Exception\BusinessRuleViolation;

final class PricingService
{
    public function quote(TripPortion $portion, int $quantity): PortionPrice
    {
        try {
            return new PortionPrice(
                $portion->trip()->quotePortion($portion->boarding, $portion->alighting),
                $quantity,
            );
        } catch (\InvalidArgumentException|\DomainException $exception) {
            throw new BusinessRuleViolation(BusinessError::INVALID_PRICE, $exception);
        }
    }
}
