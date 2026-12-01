<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\{Capacity, Time, TripPortion};
use App\Enum\TripStatus;
use App\Repository\BookingRepository;
use Psr\Clock\ClockInterface;

final class AvailabilityService
{
    public function __construct(private readonly BookingRepository $bookings, private readonly ClockInterface $clock)
    {
    }

    /** Advisory physical residual. An in-progress trip is not necessarily open to new bookings. */
    public function remaining(TripPortion $portion): int
    {
        $trip = $portion->trip();
        $boarding = $portion->boarding->getScheduledDepartureAt();
        if (!in_array($trip->getStatus(), [TripStatus::PUBLISHED, TripStatus::IN_PROGRESS], true)
            || $boarding === null || $boarding <= Time::utc($this->clock->now())
        ) {
            return 0;
        }

        return min($this->residual($portion, $portion->start(), $portion->end()));
    }

    /** @param array<int, TripPortion> $portions @return array<int, int> */
    public function remainingForTrips(array $portions): array
    {
        $intervals = $this->bookings->confirmedIntervalsForTrips(array_keys($portions));
        $remaining = [];
        $now = Time::utc($this->clock->now());
        foreach ($portions as $id => $portion) {
            $departure = $portion->boarding->getScheduledDepartureAt();
            $remaining[$id] = $portion->trip()->getStatus() !== TripStatus::PUBLISHED || $departure === null || $departure <= $now
                ? 0
                : min(Capacity::remaining($portion->trip()->getSeatCapacity(), $portion->start(), $portion->end(), $intervals[$id] ?? []));
        }

        return $remaining;
    }

    /** Called while holding the Trip write lock; refuse overcapacity anywhere on the itinerary. */
    public function forConfirmation(TripPortion $portion): int
    {
        $stops = $portion->trip()->getStops();
        $whole = TripPortion::between($portion->trip(), $stops[0], $stops[count($stops) - 1]);
        $residual = $this->residual($whole, $whole->start(), $whole->end());

        return min(array_slice($residual, $portion->start() - $whole->start(), $portion->end() - $portion->start()));
    }

    /** @return list<int> */
    private function residual(TripPortion $portion, int $start, int $end): array
    {
        $trip = $portion->trip();
        $tripId = $trip->getId() ?? throw new \LogicException('Availability requires a persisted trip.');

        return Capacity::remaining($trip->getSeatCapacity(), $start, $end, $this->bookings->confirmedIntervals($tripId, $start, $end));
    }
}
