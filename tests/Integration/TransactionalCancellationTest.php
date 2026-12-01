<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\{Booking, Trip, TripStop, User};
use App\Enum\BusinessError;
use App\Exception\InconsistentTripData;

final class TransactionalCancellationTest extends CommittedBusinessTestCase
{
    public function testRoundedPassengerRefundAndRepeatedCancellationLeaveImmutableHistory(): void
    {
        $f = $this->fixture(firstPrice: 10001);
        [$a, $b] = $f['stops'];
        [$passenger, , $admin] = $f['riders'];
        $booking = $this->booking()->reserve($passenger, $f['trip'], $a, $b, 1);
        $id = $booking->getId();
        $cancel = $this->cancellations();
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $cancel->cancelPassengerBooking($admin, $id, 'Pas propriétaire'));
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelPassengerBooking($passenger, $id, str_repeat('a', 256)));
        $this->clock->modify('2026-12-04T07:59:59Z');
        self::assertSame(5000, $cancel->cancelPassengerBooking($passenger, $id, 'Retard personnel'));
        $before = $this->history($id);
        self::assertSame(10001, $before['amount_cents']);
        self::assertSame(5000, $before['refunded_amount_cents']);
        self::assertSame('2026-12-04 07:59:59', $before['cancelled_at']);
        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelPassengerBooking($passenger, $id, 'Autre motif'));
        self::assertSame($before, $this->history($id));
    }

    public function testBoardingBoundaryAndDelayedPublishedStatus(): void
    {
        $f = $this->fixture();
        [$a, $b, $c] = $f['stops'];
        [$first, $second] = $f['riders'];
        $p = $this->booking()->reserve($first, $f['trip'], $a, $b, 1);
        $q = $this->booking()->reserve($second, $f['trip'], $b, $c, 1);
        $cancel = $this->cancellations();
        $before = $this->history($p->getId());

        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelPassengerBooking($first, $p->getId(), 'À l’embarquement'));
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelDriverTrip($f['driver'], $f['trip'], 'À l’heure du départ'));
        $this->clock->modify('2026-12-04T10:00:00Z');
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelPassengerBooking($first, $p->getId(), 'En retard'));
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelDriverTrip($f['driver'], $f['trip'], 'Départ déjà prévu'));
        self::assertSame($before, $this->history($p->getId()));
        self::assertSame(3000, $cancel->cancelPassengerBooking($second, $q->getId(), 'Avant mon embarquement'));
        self::assertSame('published', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$f['trip']]));
    }

    public function testDriverRefundsActiveRowsButNeverReopensFinalizedCancellation(): void
    {
        $f = $this->fixture();
        [$a, $b, $c] = $f['stops'];
        [$first, $second, $third] = $f['riders'];
        $p = $this->booking()->reserve($first, $f['trip'], $a, $b, 1);
        $q = $this->booking()->reserve($second, $f['trip'], $a, $c, 1);
        $r = $this->booking()->reserve($third, $f['trip'], $b, $c, 1);
        $pending = new Booking(
            $this->em->find(Trip::class, $f['trip']), $this->em->find(User::class, $first),
            $this->em->find(TripStop::class, $a), $this->em->find(TripStop::class, $b), 1,
            'LEGACY-'.strtoupper(bin2hex(random_bytes(7))), $this->clock->now(),
        );
        $this->em->persist($pending);
        $this->em->flush();
        $lock = $this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']]);

        $this->clock->modify('2026-12-03T10:00:00Z');
        $cancel = $this->cancellations();
        self::assertSame(3750, $cancel->cancelPassengerBooking($first, $p->getId(), 'Passager déjà remboursé'));
        $snapshot = $this->history($p->getId());
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $cancel->cancelDriverTrip($third, $f['trip'], 'Tiers administrateur'));
        $this->clock->modify('2026-12-04T07:59:59Z');
        $cancel->cancelDriverTrip($f['driver'], $f['trip'], 'Annulation du conducteur');

        self::assertSame($snapshot, $this->history($p->getId()));
        foreach ([$q, $r] as $booking) {
            $row = $this->history($booking->getId());
            self::assertSame('cancelled', $row['booking_status']);
            self::assertSame('refunded', $row['payment_status']);
            self::assertSame($row['amount_cents'], $row['refunded_amount_cents']);
        }
        self::assertSame('cancelled', $this->observer->fetchOne('SELECT status FROM booking WHERE id = ?', [$pending->getId()]));
        self::assertSame(0, (int) $this->observer->fetchOne('SELECT COUNT(*) FROM payment WHERE booking_id = ?', [$pending->getId()]));
        self::assertSame(['status' => 'cancelled', 'itinerary_locked_at' => $lock], $this->observer->fetchAssociative(
            'SELECT status, itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']],
        ));
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $cancel->cancelDriverTrip($f['driver'], $f['trip'], 'Rejeu'));
        $this->rejects(BusinessError::BOOKING_NOT_ALLOWED, fn () => $this->booking()->reserve($second, $f['trip'], $a, $c, 1));
    }

    public function testDriverCancellationRollsBackWhenSecondPaymentIsInconsistent(): void
    {
        $f = $this->fixture();
        [$a, $b] = $f['stops'];
        $p = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, 1);
        $q = $this->booking()->reserve($f['riders'][1], $f['trip'], $a, $b, 1);
        $before = $this->history($p->getId());
        $this->observer->delete('payment', ['booking_id' => $q->getId()]);

        try {
            $this->cancellations()->cancelDriverTrip($f['driver'], $f['trip'], 'Doit être atomique');
            self::fail('Confirmed bookings require a payment.');
        } catch (InconsistentTripData) {
            self::assertFalse($this->em->getConnection()->isTransactionActive());
        }
        self::assertSame($before, $this->history($p->getId()));
        self::assertSame('confirmed', $this->observer->fetchOne('SELECT status FROM booking WHERE id = ?', [$q->getId()]));
        self::assertSame('published', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$f['trip']]));
    }

    public function testZeroCentimeRefundDoesNotAttemptAnInvalidTransition(): void
    {
        $f = $this->fixture(firstPrice: 1);
        [$a, $b] = $f['stops'];
        $booking = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, 1);
        $this->clock->modify('2026-12-04T07:59:59Z');
        self::assertSame(0, $this->cancellations()->cancelPassengerBooking($f['riders'][0], $booking->getId(), 'Arrondi au centime'));
        $row = $this->history($booking->getId());
        self::assertSame('cancelled', $row['booking_status']);
        self::assertSame('paid', $row['payment_status']);
        self::assertSame(0, $row['refunded_amount_cents']);
        self::assertNull($row['refunded_at']);
    }

    private function history(int $id): array
    {
        return $this->observer->fetchAssociative(
            'SELECT b.status AS booking_status, b.cancelled_at, b.cancellation_reason,
                    p.status AS payment_status, p.amount_cents, p.refunded_amount_cents, p.refunded_at
               FROM booking b JOIN payment p ON p.booking_id = b.id WHERE b.id = ?', [$id],
        );
    }
}
