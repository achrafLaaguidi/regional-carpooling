<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Time;
use App\Entity\Trip;
use App\Enum\{BookingStatus, BusinessError};
use App\Exception\BusinessRuleViolation;
use App\Repository\BookingRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class TripLifecycleService
{
    public function __construct(
        private readonly TripTransaction $transactions,
        private readonly BookingRepository $bookings,
        private readonly PaymentService $payments,
        private readonly ClockInterface $clock,
    ) {
    }

    public function publish(int $actorId, int $tripId): void
    {
        $this->asOwner($actorId, $tripId, static fn (Trip $trip, DateTimeImmutable $at) => $trip->publish($at));
    }

    public function start(int $actorId, int $tripId): void
    {
        $this->asOwner($actorId, $tripId, static fn (Trip $trip, DateTimeImmutable $at) => $trip->start($at));
    }

    public function complete(int $actorId, int $tripId): void
    {
        $this->asOwner($actorId, $tripId, function (Trip $trip, DateTimeImmutable $at) use ($tripId): void {
            $trip->complete($at);
            $confirmed = $this->bookings->forTripInStatuses($tripId, BookingStatus::CONFIRMED);
            $payments = $this->payments->forBookings($confirmed);
            foreach ($confirmed as $booking) {
                $this->payments->refundable($booking, $payments[$booking->getId()] ?? null);
                $booking->complete($at);
            }
        });
    }

    /** @param callable(Trip, DateTimeImmutable): void $transition */
    private function asOwner(int $actorId, int $tripId, callable $transition): void
    {
        $this->transactions->run($tripId, function (Trip $trip) use ($actorId, $transition): void {
            if ($trip->getDriver()->getId() !== $actorId) {
                throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            }
            try {
                $transition($trip, Time::utc($this->clock->now()));
            } catch (\DomainException|\InvalidArgumentException $exception) {
                throw new BusinessRuleViolation(BusinessError::INVALID_TRIP_TRANSITION, $exception);
            }
        });
    }
}
