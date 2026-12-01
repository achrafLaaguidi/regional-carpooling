<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\TripPortion;
use App\Entity\{Booking, Payment, Trip, TripStop, User};
use App\Enum\BusinessError;
use App\Exception\InconsistentTripData;
use App\Service\PaymentSimulator;
use Doctrine\DBAL\Connection;

final class TransactionalBookingTest extends CommittedBusinessTestCase
{
    public function testCommittedFullBookingAndSnapshot(): void
    {
        $f = $this->fixture(4);
        [$a, , $c] = $f['stops'];
        $booking = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $c, 2);
        $row = $this->observer->fetchAssociative('SELECT b.unit_price_cents, b.total_price_cents, b.status, b.seat_count,
            p.amount_cents, p.status AS payment_status FROM booking b JOIN payment p ON p.booking_id = b.id WHERE b.id = ?', [$booking->getId()]);
        self::assertSame(['unit_price_cents' => 13500, 'total_price_cents' => 27000, 'status' => 'confirmed',
            'seat_count' => 2, 'amount_cents' => 27000, 'payment_status' => 'paid'], $row);
        self::assertNotNull($this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']]));
    }

    public function testAdjacentReservationsAndApprovedIntermediateCancellationScenario(): void
    {
        $f = $this->fixture();
        [$a, $b, $c] = $f['stops'];
        [$first, $second, $third] = $f['riders'];
        $service = $this->booking();
        $outbound = $service->reserve($first, $f['trip'], $a, $b, 2);
        $onward = $service->reserve($second, $f['trip'], $b, $c, 2);
        $lock = $this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']]);
        self::assertNotNull($lock);
        $this->assertCapacity($f['trip'], $a, $c, 0);
        $this->rejects(BusinessError::INSUFFICIENT_SEATS, fn () => $service->reserve($third, $f['trip'], $a, $c, 1));

        $this->clock->modify('2026-12-03T08:00:00Z'); // exactly 24 elapsed hours
        $cancellation = $this->cancellations();
        self::assertSame(15000, $cancellation->cancelPassengerBooking($first, $outbound->getId(), 'Changement de programme'));
        $this->assertCapacity($f['trip'], $a, $b, 2);
        $this->assertCapacity($f['trip'], $b, $c, 0);
        $this->rejects(BusinessError::INSUFFICIENT_SEATS, fn () => $service->reserve($third, $f['trip'], $a, $c, 1));

        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->lifecycle()->start($f['driver'], $f['trip']);
        $this->clock->modify('2026-12-04T10:00:00Z');
        $this->rejects(BusinessError::BOOKING_NOT_ALLOWED, fn () => $service->reserve($third, $f['trip'], $b, $c, 1));
        self::assertSame(6000, $cancellation->cancelPassengerBooking($second, $onward->getId(), 'Annulation avant mon embarquement'));
        $this->assertCapacity($f['trip'], $b, $c, 2);
        $this->assertCapacity($f['trip'], $a, $b, 0); // departed segments are not available
        self::assertSame('in_progress', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$f['trip']]));
        self::assertSame($lock, $this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']]));
        self::assertSame(
            ['status' => 'refunded', 'refunded_amount_cents' => 15000],
            $this->observer->fetchAssociative('SELECT status, refunded_amount_cents FROM payment WHERE booking_id = ?', [$outbound->getId()]),
        );
        self::assertSame(
            ['status' => 'partially_refunded', 'refunded_amount_cents' => 6000],
            $this->observer->fetchAssociative('SELECT status, refunded_amount_cents FROM payment WHERE booking_id = ?', [$onward->getId()]),
        );
    }

    public function testBadActorQuantityAndEndpointsAreRejected(): void
    {
        $f = $this->fixture();
        $other = $this->fixture(publish: false);
        [$a, $b, $c] = $f['stops'];
        $reserve = fn (int $actor, int $from, int $to, int $quantity) => $this->booking()->reserve($actor, $f['trip'], $from, $to, $quantity);
        $rider = $f['riders'][0];
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $reserve($f['driver'], $a, $c, 1));
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $reserve(0, $a, $c, 1));
        foreach ([[$a, $a], [$c, $b], [$a, $other['stops'][2]], [0, $c]] as [$from, $to]) {
            $this->rejects(BusinessError::INVALID_PORTION, fn () => $reserve($rider, $from, $to, 1));
        }
        foreach ([-1, 0, 3] as $quantity) {
            $this->rejects(BusinessError::BOOKING_NOT_ALLOWED, fn () => $reserve($rider, $a, $c, $quantity));
        }
        $this->rejects(BusinessError::BOOKING_NOT_ALLOWED, fn () => $this->booking()->reserve(
            $rider, $other['trip'], $other['stops'][0], $other['stops'][2], 1,
        ));
        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->rejects(BusinessError::BOOKING_NOT_ALLOWED, fn () => $reserve($rider, $b, $c, 1));
        self::assertSame(0, (int) $this->observer->fetchOne('SELECT COUNT(*) FROM booking WHERE trip_id = ?', [$f['trip']]));
    }

    public function testSimulatedPaymentFailureRollsBackEvenAnExecutedTestProbe(): void
    {
        $f = $this->fixture();
        $cityId = $f['cities'][0];
        $probe = new class ($this->em->getConnection(), $cityId) implements PaymentSimulator {
            public function __construct(private readonly Connection $db, private readonly int $city) {}
            public function approve(int $amountCents): bool
            {
                $this->db->update('city', ['name' => 'Temporary rollback probe'], ['id' => $this->city]);
                return false;
            }
        };
        [$a, , $c] = $f['stops'];
        $paymentsBefore = $this->observer->fetchOne('SELECT COUNT(*) FROM payment');
        $this->rejects(BusinessError::PAYMENT_DECLINED, fn () => $this->booking($probe)->reserve($f['riders'][0], $f['trip'], $a, $c, 2));
        self::assertSame('Agadir', $this->observer->fetchOne('SELECT name FROM city WHERE id = ?', [$cityId]));
        self::assertSame(0, (int) $this->observer->fetchOne('SELECT COUNT(*) FROM booking WHERE trip_id = ?', [$f['trip']]));
        self::assertSame($paymentsBefore, $this->observer->fetchOne('SELECT COUNT(*) FROM payment'));
        self::assertNull($this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']]));
        $this->assertCapacity($f['trip'], $a, $c, 2);
    }

    public function testHistoricalOvercapacityBlocksReservationsEvenOnAnotherPortion(): void
    {
        $f = $this->fixture();
        [$a, $b, $c] = $f['stops'];
        $booking = $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, 1);
        $this->observer->update('booking', ['seat_count' => 3, 'total_price_cents' => 22500], ['id' => $booking->getId()]);
        $this->expectException(InconsistentTripData::class);
        $this->booking()->reserve($f['riders'][1], $f['trip'], $b, $c, 1);
    }

    public function testLegacyPendingBookingWithFailedPaymentDoesNotHoldCapacity(): void
    {
        $f = $this->fixture(capacity: 1);
        [$a, , $c] = $f['stops'];
        [$one, $two] = $f['riders'];
        $at = $this->clock->now();
        $pending = new Booking(
            $this->em->find(Trip::class, $f['trip']), $this->em->find(User::class, $one),
            $this->em->find(TripStop::class, $a), $this->em->find(TripStop::class, $c), 1,
            'PENDING-'.strtoupper(bin2hex(random_bytes(6))), $at,
        );
        $failed = new Payment($pending, 'DECLINED-'.strtoupper(bin2hex(random_bytes(6))), $at);
        $failed->markFailed();
        $this->em->persist($pending);
        $this->em->persist($failed);
        $this->em->flush();
        $this->assertCapacity($f['trip'], $a, $c, 1);

        $booking = $this->booking()->reserve($two, $f['trip'], $a, $c, 1);
        $this->assertCapacity($f['trip'], $a, $c, 0);
        self::assertSame('confirmed', $this->observer->fetchOne('SELECT status FROM booking WHERE id = ?', [$booking->getId()]));
        self::assertSame('failed', $this->observer->fetchOne('SELECT status FROM payment WHERE booking_id = ?', [$pending->getId()]));
    }

    private function assertCapacity(int $tripId, int $from, int $to, int $expected): void
    {
        $trip = $this->em->find(Trip::class, $tripId);
        self::assertSame($expected, $this->availability()->remaining(TripPortion::resolve($trip, $from, $to)));
    }
}
