<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\{Capacity, Money, TripPortion};
use App\Entity\{City, Trip, User, Vehicle};
use App\Enum\BusinessError;
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use App\Service\PricingService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CapacityPricingTest extends TestCase
{
    #[DataProvider('intervals')]
    public function testCapacitySweep(int $start, int $end, array $bookings, array $expected): void
    {
        self::assertSame($expected, Capacity::remaining(4, $start, $end, array_map(
            static fn (array $b): array => ['from' => $b[0], 'to' => $b[1], 'seats' => $b[2]], $bookings,
        )));
    }

    public static function intervals(): iterable
    {
        yield 'empty' => [0, 2, [], [4, 4]];
        yield 'whole journey' => [0, 2, [[0, 2, 2]], [2, 2]];
        yield 'partial' => [0, 2, [[1, 2, 3]], [4, 1]];
        yield 'touching intervals reuse seats' => [0, 2, [[0, 1, 4], [1, 2, 4]], [0, 0]];
        yield 'touching without overlap on request' => [1, 2, [[0, 1, 4]], [4]];
        yield 'bottleneck' => [0, 2, [[0, 1, 2], [1, 2, 1], [0, 2, 1]], [1, 2]];
        yield 'clip an interval at both ends' => [1, 2, [[0, 3, 1]], [3]];
    }

    public function testCorruptedOvercapacityIsNotReturnedAsNegativeSeats(): void
    {
        $this->expectException(InconsistentTripData::class);
        Capacity::remaining(4, 0, 2, [
            ['from' => 0, 'to' => 2, 'seats' => 3],
            ['from' => 1, 'to' => 2, 'seats' => 2],
        ]);
    }

    public function testPortionPricingIsIntegerAndAcceptsZero(): void
    {
        $trip = $this->trip(7500, 6000);
        [$a, $b, $c] = $trip->getStops();
        $pricing = new PricingService();
        self::assertSame(7500, $pricing->quote(TripPortion::between($trip, $a, $b), 1)->totalPriceCents);
        $quote = $pricing->quote(TripPortion::between($trip, $a, $c), 2);
        self::assertSame(13500, $quote->unitPriceCents);
        self::assertSame(27000, $quote->totalPriceCents);
        self::assertSame('MAD', $quote::CURRENCY);
        $free = $this->trip(0, 0);
        self::assertSame(0, $pricing->quote(TripPortion::between($free, $free->getStops()[0], $free->getStops()[2]), 4)->totalPriceCents);
    }

    public function testMissingSegmentCannotBeQuoted(): void
    {
        $trip = $this->trip(7500, null);
        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage(BusinessError::INVALID_PORTION->value);
        TripPortion::between($trip, $trip->getStops()[0], $trip->getStops()[2]);
    }

    #[DataProvider('invalidPrices')]
    public function testInvalidQuantityOrOverflow(int $first, int $second, int $quantity): void
    {
        $trip = $this->trip($first, $second);
        $this->expectException(BusinessRuleViolation::class);
        $this->expectExceptionMessage(BusinessError::INVALID_PRICE->value);
        (new PricingService())->quote(TripPortion::between($trip, $trip->getStops()[0], $trip->getStops()[2]), $quantity);
    }

    public static function invalidPrices(): iterable
    {
        yield [1, 0, 0];
        yield [Money::MAX_CENTS, 1, 1];
        yield [Money::MAX_CENTS, 0, PHP_INT_MAX];
        yield 'zero price still needs a SQL integer quantity' => [0, 0, 2_147_483_648];
    }

    private function trip(int $first, ?int $second): Trip
    {
        $at = new DateTimeImmutable('2026-12-04T08:00:00Z');
        $driver = new User('Conducteur', 'Fictif', 'driver@example.test', $at);
        $vehicle = new Vehicle($driver, 'Dacia', 'Logan', 'Gris', 'BIZ001', 4, $at);
        $trip = new Trip($driver, $vehicle, 4, $at);
        $a = $trip->addStop(new City('Agadir', 'agadir'), null, $at);
        $b = $trip->addStop(new City('Marrakech', 'marrakech'), $at->modify('+2 hours'), $at->modify('+3 hours'));
        $c = $trip->addStop(new City('Casablanca', 'casablanca'), $at->modify('+6 hours'), null);
        $trip->addSegment($a, $b, $first);
        if ($second !== null) {
            $trip->addSegment($b, $c, $second);
        }

        return $trip;
    }
}
