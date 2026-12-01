<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\TripPortion;
use App\Entity\{Booking, Payment, Trip, TripStop, User};
use App\Tests\Support\CapacityOracle;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class AvailabilityOracleTest extends CommittedBusinessTestCase
{
    public function testSeededMySqlPortionsAgainstIndependentSeatEnumeration(): void
    {
        $random = new Randomizer(new Mt19937(20261201));
        $evaluated = 0;
        for ($n = 2; $n <= 6; ++$n) {
            for ($capacity = 1; $capacity <= 8; ++$capacity) {
                $f = $this->fixture(capacity: $capacity, stopCount: $n);
                $trip = $this->em->find(Trip::class, $f['trip']);
                $rider = $this->em->find(User::class, $f['riders'][0]);
                $rows = [];
                for ($i = 0; $i < 10; ++$i) {
                    $from = $random->getInt(0, $n - 2);
                    $to = $random->getInt($from + 1, $n - 1);
                    $residual = CapacityOracle::remaining($capacity, $from, $to, $rows);
                    $status = match (true) {
                        $i % 3 === 0 => 'cancelled',
                        $i % 3 === 1 || $residual === 0 => 'pending',
                        default => 'confirmed',
                    };
                    $seats = $random->getInt(1, $status === 'confirmed' ? $residual : $capacity);
                    $now = $this->clock->now();
                    $booking = new Booking(
                        $trip, $rider, $this->em->find(TripStop::class, $f['stops'][$from]),
                        $this->em->find(TripStop::class, $f['stops'][$to]), $seats,
                        'ORACLE-'.strtoupper(bin2hex(random_bytes(10))), $now,
                    );
                    if ($status === 'confirmed') {
                        $payment = new Payment($booking, 'SIM-ORACLE-'.strtoupper(bin2hex(random_bytes(8))), $now);
                        $payment->markPaid($now);
                        $this->em->persist($payment);
                        $booking->confirm($now);
                    } elseif ($status === 'cancelled') {
                        $booking->cancel('Fixture en attente annulée', $now);
                    }
                    $rows[] = compact('from', 'to', 'seats', 'status');
                    $this->em->persist($booking);
                }
                $this->em->flush();
                $service = $this->availability();
                for ($start = 0; $start < $n - 1; ++$start) {
                    for ($end = $start + 1; $end < $n; ++$end) {
                        $portion = TripPortion::resolve($trip, $f['stops'][$start], $f['stops'][$end]);
                        $expected = CapacityOracle::remaining($capacity, $start, $end, $rows);
                        self::assertSame($expected, $service->remaining($portion));
                        self::assertSame($expected, $service->forConfirmation($portion));
                        ++$evaluated;
                    }
                }
            }
        }
        self::assertSame(280, $evaluated);
    }

    public function testCompletedBookingIsHistoricalNotActiveOccupancy(): void
    {
        $f = $this->fixture(capacity: 1);
        [$a, $b] = $f['stops'];
        $this->booking()->reserve($f['riders'][0], $f['trip'], $a, $b, 1);
        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->lifecycle()->start($f['driver'], $f['trip']);
        $this->clock->modify('2026-12-04T14:00:00Z');
        $this->lifecycle()->complete($f['driver'], $f['trip']);
        $trip = $this->em->find(Trip::class, $f['trip']);
        $portion = TripPortion::resolve($trip, $a, $b);
        self::assertSame(0, $this->availability()->remaining($portion), 'Completed trips are closed.');
        self::assertSame(1, $this->availability()->forConfirmation($portion), 'Completed rows are not active occupancy.');
    }
}
