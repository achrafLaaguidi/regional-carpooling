<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Money;
use App\Entity\{Booking, Payment, Review, TripSegment, User};
use App\Enum\BusinessError;
use App\Exception\InconsistentTripData;
use PHPUnit\Framework\Attributes\DataProvider;

final class BusinessHardeningTest extends CommittedBusinessTestCase
{
    #[DataProvider('amounts')]
    public function testPaymentAndFullCancellationAtSupportedPriceBounds(int $price, int $quantity): void
    {
        $f = $this->fixture(capacity: 2, firstPrice: $price, secondPrice: 0);
        [$a, $b] = $f['stops'];
        $id = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, $quantity)->getId();
        self::assertSame(
            ['total_price_cents' => $price, 'amount_cents' => $price, 'status' => 'paid'],
            $this->observer->fetchAssociative('SELECT b.total_price_cents, p.amount_cents, p.status
                FROM booking b JOIN payment p ON p.booking_id = b.id WHERE b.id = ?', [$id]),
        );
        self::assertSame($price, $this->cancellations()->cancelPassengerBooking($f['riders'][0], $id, 'Annulation intégrale'));
        self::assertSame(
            ['status' => $price === 0 ? 'paid' : 'refunded', 'amount_cents' => $price, 'refunded_amount_cents' => $price],
            $this->observer->fetchAssociative('SELECT status, amount_cents, refunded_amount_cents FROM payment WHERE booking_id = ?', [$id]),
        );
        if ($price === Money::MAX_CENTS) {
            $this->rejects(BusinessError::INVALID_PRICE, fn () => $this->booking()->reserve($f['riders'][1], $f['trip'], $a, $b, 2));
            self::assertSame(1, $this->observer->fetchOne('SELECT COUNT(*) FROM booking WHERE trip_id = ?', [$f['trip']]));
        }
    }

    public static function amounts(): iterable
    {
        yield 'free with two seats' => [0, 2];
        yield 'one cent' => [1, 1];
        yield 'maximum' => [Money::MAX_CENTS, 1];
    }

    public function testNegativeSegmentPriceIsRejectedBeforeAnyWrite(): void
    {
        $f = $this->fixture(publish: false);
        $id = $this->observer->fetchOne('SELECT MIN(id) FROM trip_segment WHERE trip_id = ?', [$f['trip']]);
        $segment = $this->em->find(TripSegment::class, $id);
        try {
            $segment->reviseDraftPricing(-1, null);
            self::fail('Negative price was accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame(7500, $segment->getPriceCents());
        }
        self::assertSame(7500, $this->observer->fetchOne('SELECT price_cents FROM trip_segment WHERE id = ?', [$id]));
    }

    public function testPaymentEntityRefusesInvalidTransitionsAndExcessRefunds(): void
    {
        $f = $this->fixture(firstPrice: 5);
        [$a, $b] = $f['stops'];
        $id = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, 1)->getId();
        $booking = $this->em->find(Booking::class, $id);
        $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
        $now = $this->clock->now();
        $this->rejectTransition(fn () => $payment->markPaid($now));
        $this->rejectTransition(fn () => $payment->markFailed());
        $this->rejectTransition(fn () => $payment->refundTo(5, $now));
        $this->cancellations()->cancelPassengerBooking($f['riders'][0], $id, 'Pour vérifier le rejeu');
        $refund = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $id]);
        $this->rejectTransition(fn () => $refund->refundTo(5, $now));
        self::assertSame(['status' => 'refunded', 'refunded_amount_cents' => 5],
            $this->observer->fetchAssociative('SELECT status, refunded_amount_cents FROM payment WHERE booking_id = ?', [$id]));

        $second = $this->booking()->reserve($f['riders'][1], $f['trip'], $a, $b, 1);
        $secondPayment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $second]);
        // Exercise the entity with a cancelled booking and a still-paid snapshot.
        // Do not flush: the workflow, not the entity, owns cancellation persistence.
        $second->cancel('Sonde locale', $now);
        foreach ([-1, 0, 6] as $amount) {
            $this->rejectTransition(fn () => $secondPayment->refundTo($amount, $now));
        }
        self::assertSame('confirmed', $this->observer->fetchOne('SELECT status FROM booking WHERE id = ?', [$second->getId()]));
    }

    public function testMismatchedPaymentIsRejectedWithoutChangingEitherRecord(): void
    {
        $f = $this->fixture();
        [$a, $b] = $f['stops'];
        $id = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, 1)->getId();
        $this->observer->update('payment', ['amount_cents' => 7499], ['booking_id' => $id]);
        try {
            $this->cancellations()->cancelPassengerBooking($f['riders'][0], $id, 'Paiement incohérent');
            self::fail('The supplied fixture has a mismatched amount.');
        } catch (InconsistentTripData) {
            self::assertFalse($this->em->getConnection()->isTransactionActive());
        }
        self::assertSame(['status' => 'confirmed', 'cancelled_at' => null, 'amount_cents' => 7499, 'refunded_amount_cents' => 0],
            $this->observer->fetchAssociative('SELECT b.status, b.cancelled_at, p.amount_cents, p.refunded_amount_cents
                FROM booking b JOIN payment p ON p.booking_id = b.id WHERE b.id = ?', [$id]));
    }

    public function testIdenticalServiceCallsAreDistinctBookingsWhenCapacityPermits(): void
    {
        $f = $this->fixture(2);
        [$a, $b] = $f['stops'];
        $args = [$f['riders'][0], $f['trip'], $a, $b, 1];
        $one = $this->booking()->reserve(...$args);
        $two = $this->booking()->reserve(...$args);
        self::assertNotSame($one->getId(), $two->getId());
        self::assertNotSame($one->getReference(), $two->getReference());
        $this->rejects(BusinessError::INSUFFICIENT_SEATS, fn () => $this->booking()->reserve(...$args));
        self::assertSame(2, $this->observer->fetchOne("SELECT COUNT(*) FROM booking b JOIN payment p ON p.booking_id = b.id
            WHERE b.trip_id = ? AND b.passenger_id = ? AND b.status = 'confirmed' AND p.status = 'paid'", [$f['trip'], $f['riders'][0]]));
    }

    public function testUnrelatedAdministratorAndUnknownIdsCannotMutateBusinessState(): void
    {
        $f = $this->fixture();
        [$a, $b] = $f['stops'];
        $trip = $f['trip'];
        $admin = $f['riders'][2];
        $id = $this->booking()->reserve($f['riders'][0], $trip, $a, $b, 1)->getId();
        $missing = 2_147_483_647;
        $this->rejects(BusinessError::NOT_FOUND, fn () => $this->booking()->reserve($admin, $missing, $a, $b, 1));
        $this->rejects(BusinessError::NOT_FOUND, fn () => $this->cancellations()->cancelPassengerBooking($admin, $missing, 'Inconnu'));
        $this->rejects(BusinessError::NOT_FOUND, fn () => $this->reviews()->submitReview($admin, $missing, 5));
        foreach (['publish', 'start', 'complete'] as $operation) {
            $this->rejects(BusinessError::ACCESS_DENIED, fn () => $this->lifecycle()->{$operation}($admin, $trip));
            $this->rejects(BusinessError::ACCESS_DENIED, fn () => $this->lifecycle()->{$operation}($missing, $trip));
        }
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $this->cancellations()->cancelPassengerBooking($admin, $id, 'Tiers'));
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $this->cancellations()->cancelDriverTrip($admin, $trip, 'Tiers'));
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $this->reviews()->submitReview($admin, $id, 5));
        self::assertSame('published', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$trip]));
        self::assertSame(['status' => 'confirmed', 'cancelled_at' => null, 'refunded_amount_cents' => 0],
            $this->observer->fetchAssociative('SELECT b.status, b.cancelled_at, p.refunded_amount_cents
                FROM booking b JOIN payment p ON p.booking_id = b.id WHERE b.id = ?', [$id]));
        self::assertSame(0, $this->observer->fetchOne('SELECT COUNT(*) FROM review WHERE booking_id = ?', [$id]));
    }

    public function testReviewRecipientCannotBeReplacedByAnUnrelatedUser(): void
    {
        $f = $this->fixture();
        [$a, $b] = $f['stops'];
        [$rider, $unrelated] = $f['riders'];
        $id = $this->booking()->reserve($rider, $f['trip'], $a, $b, 1)->getId();
        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->lifecycle()->start($f['driver'], $f['trip']);
        $this->clock->modify('2026-12-04T14:00:00Z');
        $this->lifecycle()->complete($f['driver'], $f['trip']);
        try {
            new Review(
                $this->em->find(Booking::class, $id),
                $this->em->find(User::class, $rider),
                $this->em->find(User::class, $unrelated),
                5,
                null,
                $this->clock->now(),
            );
            self::fail('The recipient must be the other participant.');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, $this->observer->fetchOne('SELECT COUNT(*) FROM review WHERE booking_id = ?', [$id]));
        }
        $this->reviews()->submitReview($rider, $id, 5);
        self::assertSame($f['driver'], $this->observer->fetchOne('SELECT recipient_id FROM review WHERE booking_id = ?', [$id]));
    }

    private function rejectTransition(callable $operation): void
    {
        try {
            $operation();
            self::fail('Invalid payment transition was accepted.');
        } catch (\DomainException $e) {
            self::assertNotSame('', $e->getMessage());
        }
    }
}
