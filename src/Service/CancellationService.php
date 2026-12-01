<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\{CancellationPolicy, Time};
use App\Entity\{Booking, Trip};
use App\Enum\{BookingStatus, BusinessError, TripStatus};
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use App\Repository\BookingRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class CancellationService
{
    public function __construct(
        private readonly TripTransaction $transactions,
        private readonly BookingRepository $bookings,
        private readonly PaymentService $payments,
        private readonly ClockInterface $clock,
    ) {
    }

    public function cancelPassengerBooking(int $actorId, int $bookingId, string $reason): int
    {
        $reason = CancellationPolicy::reason($reason);
        $tripId = $this->bookings->tripIdFor($bookingId) ?? throw new BusinessRuleViolation(BusinessError::NOT_FOUND);

        return $this->transactions->run($tripId, function (Trip $trip) use ($bookingId, $actorId, $reason): int {
            $booking = $this->bookings->find($bookingId);
            if ($booking === null || $booking->getTrip()->getId() !== $trip->getId()) {
                throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
            }
            if ($booking->getPassenger()->getId() !== $actorId) {
                throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            }
            if ($booking->getStatus() !== BookingStatus::CONFIRMED
                || !in_array($trip->getStatus(), [TripStatus::PUBLISHED, TripStatus::IN_PROGRESS], true)
            ) {
                throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED);
            }

            $at = Time::utc($this->clock->now());
            $refund = CancellationPolicy::passengerRefund($booking->getTotalPriceCents(), $booking->getBoardingStop()->getScheduledDepartureAt(), $at);
            $payment = $this->payments->refundable($booking, $this->payments->forBookings([$booking])[$bookingId] ?? null)
                ?? throw new InconsistentTripData('Confirmed booking has no refundable payment record.');
            $this->cancelBooking($booking, $reason, $at);
            $this->payments->refund($payment, $refund, $at);

            return $refund;
        });
    }

    public function cancelDriverTrip(int $actorId, int $tripId, string $reason): void
    {
        $reason = CancellationPolicy::reason($reason);
        $this->transactions->run($tripId, function (Trip $trip) use ($actorId, $tripId, $reason): void {
            if ($trip->getDriver()->getId() !== $actorId) {
                throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            }
            $at = Time::utc($this->clock->now());
            $departure = ($trip->getStops()[0] ?? null)?->getScheduledDepartureAt();
            CancellationPolicy::assertDriverMayCancel($trip->getStatus(), $departure, $at);
            $bookings = $this->bookings->forTripInStatuses($tripId, BookingStatus::PENDING, BookingStatus::CONFIRMED);
            if ($trip->getStatus() === TripStatus::DRAFT && $bookings !== []) {
                throw new InconsistentTripData('A draft trip cannot have active bookings.');
            }
            $payments = $this->payments->forBookings($bookings);
            foreach ($bookings as $booking) {
                $payment = $this->payments->refundable($booking, $payments[$booking->getId()] ?? null);
                $this->cancelBooking($booking, $reason, $at);
                if ($payment !== null) {
                    $this->payments->refund($payment, $payment->getAmountCents(), $at);
                }
            }
            try {
                $trip->cancel($at);
            } catch (\DomainException $exception) {
                throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED, $exception);
            }
        });
    }

    private function cancelBooking(Booking $booking, string $reason, DateTimeImmutable $at): void
    {
        $tripId = $booking->getTrip()->getId();
        if ($booking->getBoardingStop()->getTrip()->getId() !== $tripId
            || $booking->getAlightingStop()->getTrip()->getId() !== $tripId
            || $booking->getBoardingStop()->getPosition() >= $booking->getAlightingStop()->getPosition()
        ) {
            throw new InconsistentTripData('A booking to cancel has inconsistent endpoints.');
        }
        try {
            $booking->cancel($reason, $at);
        } catch (\DomainException $exception) {
            throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED, $exception);
        }
    }
}
