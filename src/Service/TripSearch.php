<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\{Time, TripPortion};
use App\Exception\BusinessRuleViolation;
use App\Repository\TripRepository;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

final class TripSearch
{
    private const PAGE_SIZE = 12;

    public function __construct(
        private readonly TripRepository $trips,
        private readonly AvailabilityService $availability,
        private readonly PricingService $pricing,
        private readonly ClockInterface $clock,
    ) {
    }

    public function search(int $from, int $to, string $date, int $seats, ?array $after): array
    {
        $day = new DateTimeImmutable($date, new DateTimeZone('Africa/Casablanca'));
        $utc = static fn (DateTimeImmutable $at): string => Time::utc($at)->format('Y-m-d H:i:s');
        $now = $utc($this->clock->now());
        $items = [];
        $next = null;
        while (true) {
            $batch = $this->trips->searchCandidates($from, $to, $utc($day), $utc($day->modify('+1 day')), $now, $seats, $after);
            $trips = $this->trips->withItineraries(array_column($batch, 'id'));
            $portions = [];
            foreach ($batch as $row) {
                $portions[$row['id']] = TripPortion::resolve($trips[$row['id']], $row['boarding'], $row['alighting']);
            }
            $remaining = $this->availability->remainingForTrips($portions);
            foreach ($batch as $row) {
                $after = [$row['departure'], $row['id']];
                if ($remaining[$row['id']] < $seats) {
                    continue;
                }
                $portion = $portions[$row['id']];
                try {
                    $price = $this->pricing->quote($portion, $seats);
                } catch (BusinessRuleViolation) {
                    // The part is valid but the quantity can exceed Money's total ceiling.
                    continue;
                }
                if (count($items) === self::PAGE_SIZE) {
                    return ['items' => $items, 'next' => $next];
                }
                $items[] = [
                    'portion' => $portion, 'trip' => $portion->trip(), 'available' => $remaining[$row['id']],
                    'price' => $price,
                ];
                $next = $after;
            }
            if (count($batch) < 40) {
                return ['items' => $items, 'next' => null];
            }
        }
    }
}
