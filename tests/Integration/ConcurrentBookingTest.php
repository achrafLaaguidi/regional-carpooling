<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

final class ConcurrentBookingTest extends CommittedBusinessTestCase
{
    #[DataProvider('requests')]
    public function testIndependentWorkersSerializeAvailability(bool $overlap): void
    {
        self::assertTrue(function_exists('proc_open'), 'The concurrent acceptance test requires proc_open.');
        $fixture = $this->fixture(capacity: 1);
        [$a, $b, $c] = $fixture['stops'];
        $trip = $fixture['trip'];
        $since = hrtime(true);
        $workers = [];
        try {
            $workers['a'] = $this->worker($fixture['riders'][0], $trip, $a, $b, true, $fixture['cities'][2]);
            $first = $this->event($workers['a']['pipes'][1], 'starting');
            $before = $this->event($workers['a']['pipes'][1], 'holding');
            self::assertSame('Casablanca', $before['probe']);

            $workers['b'] = $this->worker(
                $fixture['riders'][1], $trip, $overlap ? $a : $b, $overlap ? $b : $c,
                false, $fixture['cities'][2],
            );
            $second = $this->event($workers['b']['pipes'][1], 'starting');
            $observer = (int) $this->observer->fetchOne('SELECT CONNECTION_ID()');
            self::assertCount(3, array_unique([$first['connection'], $second['connection'], $observer]));
            // Prove B has actually entered the conflicting SQL while A still holds the lock.
            $waitingState = $this->awaitLockQuery($second['connection']);
            self::assertSame(0, (int) $this->observer->fetchOne('SELECT COUNT(*) FROM booking WHERE trip_id = ?', [$trip]));

            // An independent commit is visible to two ordinary reads of A's single transaction
            // only at READ COMMITTED (the server's default session level is REPEATABLE READ).
            $this->observer->update('city', ['name' => 'Casablanca RC'], ['id' => $fixture['cities'][2]]);
            self::assertSame(7, fwrite($workers['a']['pipes'][0], "commit\n"));
            fflush($workers['a']['pipes'][0]);
            self::assertSame('Casablanca RC', $this->event($workers['a']['pipes'][1], 'resumed')['probe']);

            $one = $this->event($workers['a']['pipes'][1], 'result');
            $two = $this->event($workers['b']['pipes'][1], 'result');
            self::assertSame('committed', $one['status']);
            self::assertSame($overlap ? 'insufficient_seats' : 'committed', $two['status']);
            self::assertSame($first['session_isolation'], $one['session_isolation']);
            self::assertSame($second['session_isolation'], $two['session_isolation']);
            foreach (['a', 'b'] as $label) {
                $worker = $workers[$label];
                unset($workers[$label]);
                foreach ($worker['pipes'] as $pipe) {
                    fclose($pipe);
                }
                self::assertSame(0, proc_close($worker['process']));
            }

            $counts = $this->observer->fetchAssociative(
                "SELECT COUNT(*) AS bookings, SUM(b.status = 'confirmed') AS confirmed,
                        COUNT(p.id) AS payments, SUM(p.status = 'paid') AS paid,
                        SUM(p.refunded_amount_cents) AS refunds
                   FROM booking b LEFT JOIN payment p ON p.booking_id=b.id WHERE b.trip_id=?",
                [$trip],
            );
            $expected = $overlap ? 1 : 2;
            self::assertSame([$expected, $expected, $expected, $expected, 0], array_map('intval', array_values($counts)));
            $occupancy = [];
            for ($position = 0; $position < 2; ++$position) {
                $occupancy[] = (int) $this->observer->fetchOne(
                    "SELECT COALESCE(SUM(b.seat_count),0) FROM booking b
                      JOIN trip_stop s ON s.id=b.boarding_stop_id JOIN trip_stop e ON e.id=b.alighting_stop_id
                     WHERE b.trip_id=? AND b.status='confirmed' AND s.position<=? AND e.position>?",
                    [$trip, $position, $position],
                );
            }
            self::assertSame([1, $overlap ? 0 : 1], $occupancy);
            self::assertSame('2026-12-01 12:00:01', $this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$trip]));
            if (getenv('CARPOOL_CONCURRENCY_EVIDENCE') === '1') {
                fprintf(STDERR, "Concurrency %s: workers=%d,%d observer=%d B-state=%s; %s / %s; bookings=%d payments=%d occupancy=%s; READ COMMITTED probe; %.3fs\n",
                    $overlap ? 'overlap' : 'adjacent', $first['connection'], $second['connection'], $observer, $waitingState,
                    $one['status'], $two['status'], $counts['confirmed'], $counts['paid'], implode(',', $occupancy),
                    (hrtime(true) - $since) / 1_000_000_000,
                );
            }
        } finally {
            foreach ($workers as $worker) {
                proc_terminate($worker['process']);
                if (proc_get_status($worker['process'])['running']) {
                    proc_terminate($worker['process'], 9);
                }
                foreach ($worker['pipes'] as $pipe) {
                    fclose($pipe);
                }
                proc_close($worker['process']);
            }
        }
    }

    public static function requests(): iterable
    {
        yield 'one last place' => [true];
        yield 'adjacent portions reuse capacity' => [false];
    }

    private function awaitLockQuery(int $id): string
    {
        $deadline = hrtime(true) + 5_000_000_000;
        do {
            foreach ($this->observer->fetchAllAssociative('SHOW FULL PROCESSLIST') as $row) {
                if ((int) $row['Id'] === $id
                    && str_contains((string) $row['Info'], 'SELECT id FROM trip WHERE id =')
                    && str_contains((string) $row['Info'], 'FOR UPDATE')
                ) {
                    return $row['State'] ?: '(query present)';
                }
            }
            usleep(10_000);
        } while (hrtime(true) < $deadline);
        self::fail('Worker B did not reach the locked Trip row before the deadline.');
    }

    /** @return array{process: resource, pipes: array<int, resource>} */
    private function worker(int $actor, int $trip, int $from, int $to, bool $hold, int $city): array
    {
        $command = [PHP_BINARY];
        if (php_ini_loaded_file() !== false) {
            array_push($command, '-c', php_ini_loaded_file());
        }
        array_push($command, dirname(__DIR__).'/Workers/reserve.php', ...array_map('strval', [$actor, $trip, $from, $to, (int) $hold, $city]));
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        self::assertIsResource($process);

        return ['process' => $process, 'pipes' => $pipes];
    }

    /** @param resource $pipe */
    private function event($pipe, string $expected): array
    {
        $read = [$pipe];
        $write = $except = null;
        self::assertSame(1, stream_select($read, $write, $except, 8), 'Worker event timed out.');
        $line = fgets($pipe);
        self::assertIsString($line, 'The worker stopped before emitting the expected event.');
        $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($expected, $event['event'], json_encode($event, JSON_THROW_ON_ERROR));

        return $event;
    }
}
