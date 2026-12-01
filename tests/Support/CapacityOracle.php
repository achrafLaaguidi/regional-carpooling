<?php

declare(strict_types=1);

namespace App\Tests\Support;

final class CapacityOracle
{
    /** @param list<array{from: int, to: int, seats: int, status: string}> $bookings */
    public static function occupiedAt(int $position, array $bookings): int
    {
        $occupied = 0;
        foreach ($bookings as $booking) {
            if ($booking['status'] === 'confirmed' && in_array($position, range($booking['from'], $booking['to'] - 1), true)) {
                $occupied += $booking['seats'];
            }
        }

        return $occupied;
    }

    public static function remaining(int $capacity, int $start, int $end, array $bookings): int
    {
        $remaining = $capacity;
        foreach (range($start, $end - 1) as $position) {
            $remaining = min($remaining, $capacity - self::occupiedAt($position, $bookings));
        }

        return $remaining;
    }
}
