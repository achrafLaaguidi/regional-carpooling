<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\CapacityOracle;
use PHPUnit\Framework\Attributes\{DataProvider, Group};
use Random\Engine\Mt19937;
use Random\Randomizer;

#[Group('concurrency')]
final class BookingStressTest extends ConcurrentBusinessTestCase
{
    #[DataProvider('contention')]
    public function testConcurrentBookingsHaveConsistentCommittedPayments(
        int $capacity,
        int $stops,
        array $requests,
        ?int $expected,
    ): void {
        $counts = $this->runRound($capacity, $stops, $requests);
        if ($expected !== null) {
            self::assertSame($expected, $counts['committed']);
        } else {
            self::assertGreaterThan(0, $counts['insufficient_seats']);
        }
        self::assertSame(0, $counts['temporary_conflict']);
        self::evidence('booking round', ['capacity' => $capacity, 'stops' => $stops, 'requests' => count($requests)] + $counts);
    }

    public static function contention(): iterable
    {
        yield 'eight passengers three seats' => [3, 3, array_fill(0, 8, [0, 1, 1]), 3];
        yield 'three versus two seats' => [4, 3, [[0, 1, 3], [0, 1, 2]], 1];
        yield 'adjacent portions' => [1, 3, [[0, 1, 1], [1, 2, 1]], 2];
        yield 'nested and overlapping' => [3, 4, [[0, 3, 1], [1, 2, 2], [0, 2, 2], [1, 3, 2]], null];
    }

    #[Group('stress')]
    public function testTenSeededRoundsOfSixWorkers(): void
    {
        $seed = 20261205;
        $random = new Randomizer(new Mt19937($seed));
        $since = hrtime(true);
        $totals = ['committed' => 0, 'insufficient_seats' => 0, 'temporary_conflict' => 0];
        for ($round = 0; $round < 10; ++$round) {
            $capacity = $random->getInt(2, 4);
            $requests = match ($round % 3) {
                0 => array_fill(0, 6, [0, 1, 1]),
                1 => [[0, 1, $capacity], [1, 2, $capacity], [2, 3, $capacity], [0, 1, 1], [1, 2, 1], [2, 3, 1]],
                2 => [[0, 3, 2], [1, 2, 1], [1, 3, 2], [0, 2, 2], [2, 3, 1], [0, 1, 1]],
            };
            $counts = $this->runRound($capacity, 4, $random->shuffleArray($requests));
            foreach ($totals as $status => $count) {
                $totals[$status] += $counts[$status];
            }
        }
        self::assertGreaterThan(0, $totals['committed']);
        self::assertGreaterThan(0, $totals['insufficient_seats']);
        self::assertSame(60, array_sum($totals));
        self::evidence('bounded stress', ['seed' => $seed, 'rounds' => 10, 'workers_per_round' => 6, 'attempts' => 60]
            + $totals + ['unexpected' => 0, 'integrity_violations' => 0, 'seconds' => round((hrtime(true) - $since) / 1e9, 3)]);
        self::assertSame(0, $totals['temporary_conflict'], 'Unexpected infrastructure contention under the configured lock timeout.');
    }

    private function runRound(int $capacity, int $stops, array $requests): array
    {
        $f = $this->fixture(capacity: $capacity, stopCount: $stops, riderCount: count($requests));
        $workers = [];
        foreach ($requests as $index => [$from, $to, $seats]) {
            [$workers[]] = $this->launch('book', $f['riders'][$index], $f['trip'], [$f['stops'][$from], $f['stops'][$to], $seats], gate: true);
        }
        foreach ($workers as $worker) {
            $worker->send('go');
        }
        $counts = ['committed' => 0, 'insufficient_seats' => 0, 'temporary_conflict' => 0];
        $ids = [];
        foreach ($workers as $worker) {
            $result = $this->finish($worker);
            self::assertArrayHasKey($result['status'], $counts);
            ++$counts[$result['status']];
            if ($result['status'] === 'committed') {
                $ids[] = $result['id'];
            }
        }
        $history = $this->history($f['trip']);
        sort($ids);
        self::assertSame($ids, array_column($history, 'id'));
        foreach ($history as $row) {
            $unit = $row['from'] === 0 ? 7500 + 6000 * ($row['to'] - 1) : 6000 * ($row['to'] - $row['from']);
            self::assertSame(['confirmed', 'paid', $unit * $row['seats'], $unit * $row['seats'], 0], [
                $row['status'], $row['payment'], $row['total'], $row['amount'], $row['refund'],
            ]);
        }
        $counts['occupancy'] = [];
        for ($position = 0; $position < $stops - 1; ++$position) {
            $occupancy = CapacityOracle::occupiedAt($position, $history);
            self::assertLessThanOrEqual($capacity, $occupancy);
            $counts['occupancy'][] = $occupancy;
        }
        self::assertSame(0, $this->observer->fetchOne('SELECT COUNT(*) FROM payment p LEFT JOIN booking b ON b.id = p.booking_id WHERE b.id IS NULL'));
        self::assertNotNull($this->tripState($f['trip'])['itinerary_locked_at']);

        return $counts;
    }
}
