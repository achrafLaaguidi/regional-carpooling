<?php

declare(strict_types=1);

namespace App\Geo;

use App\Domain\Money;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class RoutePricing
{
    public function __construct(#[Autowire(env: 'int:ROUTE_PRICE_CENTS_PER_KM')] public readonly int $rate)
    {
    }

    /** @param list<int> $meters @return array{segments: list<int>, total: int} */
    public function suggest(array $meters): array
    {
        if ($this->rate < 0 || $this->rate > 1000000) {
            throw new MapFailure('price_limit');
        }
        $prices = [];
        $total = 0;
        foreach ($meters as $length) {
            if ($length < 1 || $length > 2147483647) {
                throw new MapFailure('price_limit');
            }
            $km = intdiv($length, 1000);
            if ($this->rate !== 0 && $km > intdiv(Money::MAX_CENTS, $this->rate)) {
                throw new MapFailure('price_limit');
            }
            $price = $km * $this->rate + intdiv(($length % 1000) * $this->rate + 500, 1000);
            if ($price > Money::MAX_CENTS - $total) {
                throw new MapFailure('price_limit');
            }
            $prices[] = $price;
            $total += $price;
        }

        return ['segments' => $prices, 'total' => $total];
    }
}
