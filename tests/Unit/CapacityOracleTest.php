<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Capacity;
use App\Exception\InconsistentTripData;
use App\Tests\Support\CapacityOracle;
use PHPUnit\Framework\TestCase;

final class CapacityOracleTest extends TestCase
{
    public function testExhaustivePairsOnTwoAndThreeStops(): void
    {
        $valid = $overcapacity = 0;
        foreach ([2, 3] as $stops) {
            for ($capacity = 1; $capacity <= 8; ++$capacity) {
                $intervals = [];
                for ($from = 0; $from < $stops - 1; ++$from) {
                    for ($to = $from + 1; $to < $stops; ++$to) {
                        for ($seats = 1; $seats <= $capacity; ++$seats) {
                            $intervals[] = compact('from', 'to', 'seats') + ['status' => 'confirmed'];
                        }
                    }
                }
                foreach ($intervals as $one) {
                    foreach ($intervals as $two) {
                        $rows = [$one, $two];
                        $expected = CapacityOracle::remaining($capacity, 0, $stops - 1, $rows);
                        if ($expected < 0) {
                            try {
                                Capacity::remaining($capacity, 0, $stops - 1, $rows);
                                self::fail('Pre-existing overcapacity was not detected.');
                            } catch (InconsistentTripData) {
                                ++$overcapacity;
                            }
                            continue;
                        }
                        ++$valid;
                        $actual = Capacity::remaining($capacity, 0, $stops - 1, $rows);
                        self::assertSame($expected, min($actual));
                        self::assertSame($actual, Capacity::remaining($capacity, 0, $stops - 1, array_reverse($rows)));
                        foreach ($actual as $position => $residual) {
                            self::assertSame($capacity - CapacityOracle::occupiedAt($position, $rows), $residual);
                            self::assertLessThanOrEqual(Capacity::remaining($capacity, 0, $stops - 1, [$one])[$position], $residual);
                        }
                    }
                }
            }
        }
        self::assertSame(2040, $valid + $overcapacity);
        self::assertGreaterThan(0, $overcapacity);
        self::assertGreaterThan(0, $valid);
    }
}
