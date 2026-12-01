<?php

declare(strict_types=1);

namespace App\Domain;

use App\Exception\InconsistentTripData;

final class Capacity
{
    /**
     * @param iterable<array{from: int, to: int, seats: int}> $booked
     * @return list<int> Residual per segment, starting at $start.
     */
    public static function remaining(int $capacity, int $start, int $end, iterable $booked): array
    {
        if ($capacity < 1 || $start < 0 || $start >= $end) {
            throw new \InvalidArgumentException('Invalid capacity interval.');
        }

        $starts = $ends = [];
        foreach ($booked as ['from' => $from, 'to' => $to, 'seats' => $seats]) {
            if ($from < 0 || $from >= $to || $seats < 1 || $seats > $capacity) {
                throw new InconsistentTripData('Invalid confirmed booking interval or quantity.');
            }
            $from = max($from, $start);
            $to = min($to, $end);
            if ($from >= $to) {
                continue;
            }
            // Each departure/arrival bucket is itself bounded by segment capacity.
            if (($starts[$from] ?? 0) > $capacity - $seats || ($ends[$to] ?? 0) > $capacity - $seats) {
                throw new InconsistentTripData('Confirmed bookings exceed segment capacity.');
            }
            $starts[$from] = ($starts[$from] ?? 0) + $seats;
            $ends[$to] = ($ends[$to] ?? 0) + $seats;
        }

        $occupied = 0;
        $remaining = [];
        for ($position = $start; $position < $end; ++$position) {
            // At a stop, first release alighting seats, then add boarding seats.
            $occupied -= $ends[$position] ?? 0;
            $boarding = $starts[$position] ?? 0;
            if ($occupied < 0 || $boarding > $capacity - $occupied) {
                throw new InconsistentTripData('Confirmed bookings exceed segment capacity.');
            }
            $occupied += $boarding;
            $remaining[] = $capacity - $occupied;
        }

        return $remaining;
    }
}
