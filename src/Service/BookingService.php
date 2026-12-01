<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\{Time, TripPortion};
use App\Entity\{Booking, Trip, User};
use App\Enum\{BusinessError, TripStatus};
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class BookingService
{
    public function __construct(
        private readonly TripTransaction $transactions,
        private readonly AvailabilityService $availability,
        private readonly PricingService $pricing,
        private readonly PaymentService $payments,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function isOpenToNewReservations(Trip $trip, DateTimeImmutable $at): bool
    {
        $departure = ($trip->getStops()[0] ?? null)?->getScheduledDepartureAt();

        return $trip->getStatus() === TripStatus::PUBLISHED && $departure !== null && Time::utc($at) < $departure;
    }

    public function reserve(int $actorId, int $tripId, int $boardingStopId, int $alightingStopId, int $quantity, ?string $operationId = null): Booking
    {
        $reserve = function (Trip $trip) use ($actorId, $boardingStopId, $alightingStopId, $quantity): Booking {
            $actor = $this->em->find(User::class, $actorId);
            if ($actor === null || $trip->getDriver()->getId() === $actorId) {
                throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            }
            $at = Time::utc($this->clock->now());
            if (!self::isOpenToNewReservations($trip, $at)
                || $quantity < 1 || $quantity > $trip->getSeatCapacity()
            ) {
                throw new BusinessRuleViolation(BusinessError::BOOKING_NOT_ALLOWED);
            }

            $portion = TripPortion::resolve($trip, $boardingStopId, $alightingStopId);
            if ($portion->boarding->getScheduledDepartureAt() === null || $at >= $portion->boarding->getScheduledDepartureAt()) {
                throw new BusinessRuleViolation(BusinessError::BOOKING_NOT_ALLOWED);
            }
            if ($quantity > $this->availability->forConfirmation($portion)) {
                throw new BusinessRuleViolation(BusinessError::INSUFFICIENT_SEATS);
            }
            $price = $this->pricing->quote($portion, $quantity);
            try {
                $booking = new Booking(
                    $trip, $actor, $portion->boarding, $portion->alighting, $quantity,
                    'BK-'.strtoupper(bin2hex(random_bytes(14))), $at,
                );
            } catch (\InvalidArgumentException|\DomainException $exception) {
                throw new BusinessRuleViolation(BusinessError::BOOKING_NOT_ALLOWED, $exception);
            }
            if ($booking->getUnitPriceCents() !== $price->unitPriceCents || $booking->getTotalPriceCents() !== $price->totalPriceCents) {
                throw new InconsistentTripData('The booking snapshot does not match the validated price.');
            }
            $this->em->persist($booking);
            $this->payments->pay($booking, $at);
            $booking->confirm($at);

            return $booking;
        };
        try {
            if ($operationId === null) {
                return $this->transactions->run($tripId, $reserve);
            }
            $key = strtolower($operationId);
            if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $key)) {
                throw new BusinessRuleViolation(BusinessError::INVALID_OPERATION_ID);
            }
            $fingerprint = hash('sha256', implode(':', ['v1', $tripId, $boardingStopId, $alightingStopId, $quantity]));

            return $this->transactions->runForBookingRequest($actorId, $key, $fingerprint, $tripId, $reserve);
        } catch (UniqueConstraintViolationException $exception) {
            // In this workflow only newly generated booking/payment references can collide.
            throw new BusinessRuleViolation(BusinessError::TEMPORARY_CONFLICT, $exception);
        }
    }
}
