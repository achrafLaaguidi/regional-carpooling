<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\{Booking, Payment};
use App\Enum\{BookingStatus, BusinessError, PaymentStatus};
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class PaymentService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly PaymentSimulator $simulator)
    {
    }

    public function pay(Booking $booking, DateTimeImmutable $at): Payment
    {
        $this->assertTransaction();
        if ($booking->getStatus() !== BookingStatus::PENDING) {
            throw new InconsistentTripData('Only a pending booking may receive a simulated payment.');
        }
        if (!$this->simulator->approve($booking->getTotalPriceCents())) {
            throw new BusinessRuleViolation(BusinessError::PAYMENT_DECLINED);
        }
        $payment = new Payment($booking, 'SIM-'.strtoupper(bin2hex(random_bytes(14))), $at);
        $payment->markPaid($at);
        $this->em->persist($payment);

        return $payment;
    }

    /** @param list<Booking> $bookings
     * @return array<int, Payment>
     */
    public function forBookings(array $bookings): array
    {
        $this->assertTransaction();
        if ($bookings === []) {
            return [];
        }
        $ids = array_map(static fn (Booking $booking) => $booking->getId(), $bookings);
        $payments = $this->em->getRepository(Payment::class)->findBy(['booking' => $ids]);
        $byBooking = [];
        foreach ($payments as $payment) {
            $byBooking[$payment->getBooking()->getId()] = $payment;
        }

        return $byBooking;
    }

    /** Validate a historical payment before cancelling its active booking. */
    public function refundable(Booking $booking, ?Payment $payment): ?Payment
    {
        $this->assertTransaction();
        if ($payment !== null && ($payment->getBooking()->getId() !== $booking->getId()
                || $payment->getAmountCents() !== $booking->getTotalPriceCents()
                || $payment->getRefundedAmountCents() !== 0 || $payment->getRefundedAt() !== null
            )
        ) {
            throw new InconsistentTripData('The booking and payment snapshots disagree.');
        }
        if ($payment?->getStatus() === PaymentStatus::PAID && $payment->getPaidAt() !== null) {
            return $payment;
        }
        if ($booking->getStatus() === BookingStatus::PENDING
            && ($payment === null || (in_array($payment->getStatus(), [PaymentStatus::PENDING, PaymentStatus::FAILED], true)
                    && $payment->getPaidAt() === null))
        ) {
            return null;
        }

        throw new InconsistentTripData('The booking has no consistent paid payment.');
    }

    public function refund(Payment $payment, int $refundCents, DateTimeImmutable $at): void
    {
        $this->assertTransaction();
        if ($refundCents === 0) {
            return;
        }
        try {
            $payment->refundTo($refundCents, $at);
        } catch (\DomainException $exception) {
            throw new InconsistentTripData('The simulated payment cannot be refunded consistently.', 0, $exception);
        }
    }

    private function assertTransaction(): void
    {
        if (!$this->em->getConnection()->isTransactionActive()) {
            throw new \LogicException('Payment changes participate in the caller’s transaction.');
        }
    }
}
