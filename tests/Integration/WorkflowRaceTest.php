<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use PHPUnit\Framework\Attributes\{DataProvider, Group};

#[Group('concurrency')]
final class WorkflowRaceTest extends ConcurrentBusinessTestCase
{
    private const FIRST = '2026-12-03T10:00:00Z';
    private const SECOND = '2026-12-03T10:00:01Z';
    private const DEPARTURE = '2026-12-04T08:00:00Z';
    private const ARRIVAL = '2026-12-04T14:00:00Z';

    #[DataProvider('orders')]
    public function testBookingVersusDriverCancellation(bool $reverse): void
    {
        $f = $this->fixture();
        [$a, $b] = $f['stops'];
        $book = ['book', $f['riders'][0], $f['trip'], [$a, $b, 1]];
        $cancel = ['driver', $f['driver'], $f['trip'], ['Conducteur']];
        $this->race($reverse ? $cancel : $book, $reverse ? $book : $cancel, $reverse ? 'booking_not_allowed' : 'committed');
        $history = $this->history($f['trip']);
        $state = $this->tripState($f['trip']);
        self::assertSame('cancelled', $state['status']);
        if ($reverse) {
            self::assertSame([], $history);
            self::assertNull($state['itinerary_locked_at']);
        } else {
            self::assertCount(1, $history);
            self::assertSame(['cancelled', 'refunded', 7500, 7500], [
                $history[0]['status'], $history[0]['payment'], $history[0]['amount'], $history[0]['refund'],
            ]);
            self::assertSame('2026-12-03 10:00:00', $state['itinerary_locked_at']);
        }
        self::evidence('booking vs driver', ['driver_first' => $reverse, 'rows' => count($history), 'refund' => $history[0]['refund'] ?? 0]);
    }

    #[DataProvider('orders')]
    public function testPassengerVersusDriverCancellation(bool $reverse): void
    {
        [$f, $id] = $this->paid();
        $passenger = ['passenger', $f['riders'][0], $f['trip'], [$id, 'Passager']];
        $driver = ['driver', $f['driver'], $f['trip'], ['Conducteur']];
        $lock = $this->tripState($f['trip'])['itinerary_locked_at'];
        $this->race($reverse ? $driver : $passenger, $reverse ? $passenger : $driver, $reverse ? 'cancellation_not_allowed' : 'committed');
        $this->assertCancellation($f['trip'], $reverse ? 'Conducteur' : 'Passager', $reverse ? 7501 : 3750);
        self::assertSame('cancelled', $this->tripState($f['trip'])['status']);
        self::assertSame($lock, $this->tripState($f['trip'])['itinerary_locked_at']);
    }

    #[DataProvider('orders')]
    public function testDuplicateCancellations(bool $driver): void
    {
        [$f, $id] = $this->paid();
        $op = $driver ? 'driver' : 'passenger';
        $actor = $driver ? $f['driver'] : $f['riders'][0];
        $this->race(
            [$op, $actor, $f['trip'], $driver ? ['Premier'] : [$id, 'Premier']],
            [$op, $actor, $f['trip'], $driver ? ['Second'] : [$id, 'Second']],
            'cancellation_not_allowed',
        );
        $this->assertCancellation($f['trip'], 'Premier', $driver ? 7501 : 3750);
        self::assertSame($driver ? '2026-12-03 10:00:00' : null, $this->tripState($f['trip'])['cancelled_at']);
    }

    public function testDuplicateReviewAndOppositeDirection(): void
    {
        [$f, $id] = $this->paid();
        $this->startTrip($f);
        $this->clock->modify(self::ARRIVAL);
        $this->lifecycle()->complete($f['driver'], $f['trip']);
        $rider = $f['riders'][0];
        $driver = $f['driver'];
        $this->race(
            ['review', $rider, $f['trip'], [$id, 5, 'Premier']],
            ['review', $rider, $f['trip'], [$id, 1, 'Second']],
            'duplicate_review', self::ARRIVAL, '2026-12-04T14:00:01Z',
        );
        $this->reviews()->submitReview($driver, $id, 4);
        self::assertSame([
            ['author_id' => $rider, 'recipient_id' => $driver, 'rating' => 5],
            ['author_id' => $driver, 'recipient_id' => $rider, 'rating' => 4],
        ], $this->observer->fetchAllAssociative('SELECT author_id, recipient_id, rating FROM review WHERE booking_id = ? ORDER BY id', [$id]));
    }

    public function testIndependentTripCommitsBeforeReleasingHeldTrip(): void
    {
        $one = $this->fixture();
        $two = $this->fixture();
        [$hold] = $this->launch('book', $one['riders'][0], $one['trip'], [...array_slice($one['stops'], 0, 2), 1], pause: true);
        $hold->event('clock');
        [$other] = $this->launch('book', $two['riders'][0], $two['trip'], [...array_slice($two['stops'], 0, 2), 1]);
        $this->finish($other, 'committed');
        self::assertSame([], $this->history($one['trip']));
        self::assertCount(1, $this->history($two['trip']));
        $hold->send(self::FIRST);
        $this->finish($hold, 'committed');
        self::assertCount(1, $this->history($one['trip']));
    }

    #[DataProvider('orders')]
    public function testDraftModificationVersusPublication(bool $reverse): void
    {
        $f = $this->fixture(publish: false);
        $draft = ['draft', $f['riders'][2], $f['trip'], [1]];
        $publish = ['publish', $f['driver'], $f['trip'], []];
        $this->race($reverse ? $publish : $draft, $reverse ? $draft : $publish, $reverse ? 'draft_access_denied' : 'committed');
        $second = ['draft_price', $f['riders'][2], $f['trip'], [9999]];
        $first = ['book', $f['riders'][0], $f['trip'], [...array_slice($f['stops'], 0, 2), 1]];
        $this->race($first, $second, 'draft_access_denied', self::SECOND, '2026-12-03T10:00:02Z');
        self::assertSame($reverse ? 2 : 1, $this->observer->fetchOne('SELECT seat_capacity FROM trip WHERE id = ?', [$f['trip']]));
        $row = $this->history($f['trip'])[0];
        self::assertSame(['confirmed', 7500, 7500], [$row['status'], $row['total'], $row['amount']]);
        self::assertNotNull($this->tripState($f['trip'])['itinerary_locked_at']);
        self::assertSame(7500, $this->observer->fetchOne(
            'SELECT price_cents FROM trip_segment WHERE trip_id = ? AND from_stop_id = ?',
            [$f['trip'], $f['stops'][0]],
        ));
    }

    public function testConcurrentDeleteCannotRemoveANewlyReferencedCity(): void
    {
        $f = $this->fixture(publish: false);
        $stop = $f['stops'][0];
        $original = $f['cities'][0];
        $this->observer->insert('city', ['name' => 'Ville temporaire', 'slug' => 'fk-race-'.bin2hex(random_bytes(6))]);
        $city = (int) $this->observer->lastInsertId();
        try {
            $this->observer->beginTransaction();
            try {
                // Test-only uncommitted reference; the other connection's ordinary SELECT cannot see it.
                $this->observer->update('trip_stop', ['city_id' => $city], ['id' => $stop]);
                [$worker, $connection] = $this->launch('delete_city', $f['riders'][2], $f['trip'], [$city]);
                self::assertSame(0, $worker->event('delete_check')['references']);
                $worker->send('delete');
                $this->awaitQuery($connection, 'DELETE FROM city WHERE id', '');
                $this->observer->commit();
            } finally {
                if ($this->observer->isTransactionActive()) {
                    $this->observer->rollBack();
                }
            }
            self::assertSame(1451, (int) $this->finish($worker, 'referenced_city')['sql_error']);
            self::assertSame($city, $this->observer->fetchOne('SELECT c.id FROM city c JOIN trip_stop s ON s.city_id = c.id WHERE s.id = ?', [$stop]));
            self::evidence('restrictive FK', ['precheck_references' => 0, 'mysql_error' => 1451]);
        } finally {
            if (isset($worker)) {
                $worker->close();
            }
            $this->observer->update('trip_stop', ['city_id' => $original], ['id' => $stop]);
            $this->observer->delete('city', ['id' => $city]);
        }
    }

    #[DataProvider('beforeStart')]
    public function testBookingOrDriverCancellationVersusTripStart(string $operation, bool $startFirst): void
    {
        $f = $this->fixture();
        $trip = $f['trip'];
        $book = $operation === 'book';
        $earlier = $book ? ['book', $f['riders'][0], $trip, [...array_slice($f['stops'], 0, 2), 1]]
            : ['driver', $f['driver'], $trip, ['Avant départ']];
        $start = ['start', $f['driver'], $trip, []];
        if ($startFirst) {
            $this->race($start, $earlier, $book ? 'booking_not_allowed' : 'cancellation_not_allowed', self::DEPARTURE, self::DEPARTURE);
        } else {
            $this->race($earlier, $start, $book ? 'committed' : 'invalid_trip_transition', '2026-12-04T07:59:59Z', self::DEPARTURE);
        }
        self::assertSame(!$book && !$startFirst ? 'cancelled' : 'in_progress', $this->tripState($trip)['status']);
        self::assertCount($book && !$startFirst ? 1 : 0, $this->history($trip));
    }

    #[DataProvider('duringCompletion')]
    public function testCompletionRaces(string $operation): void
    {
        [$f, $id] = $this->paid(intermediate: true);
        $this->startTrip($f);
        $trip = $f['trip'];
        $complete = ['complete', $f['driver'], $trip, []];
        $rider = $f['riders'][0];
        match ($operation) {
            'passenger_first' => $this->race(['passenger', $rider, $trip, [$id, 'Avant embarquement']], $complete, 'committed', '2026-12-04T10:59:59Z', self::ARRIVAL),
            'complete_first' => $this->race($complete, ['passenger', $rider, $trip, [$id, 'Après arrivée']], 'cancellation_not_allowed', self::ARRIVAL, self::ARRIVAL),
            'review' => $this->race($complete, ['review', $rider, $trip, [$id, 5]], 'committed', self::ARRIVAL, self::ARRIVAL),
            'complete_duplicate' => $this->race($complete, $complete, 'invalid_trip_transition', self::ARRIVAL, '2026-12-04T14:00:01Z'),
        };
        $state = $this->tripState($trip);
        self::assertSame('completed', $state['status']);
        self::assertSame('2026-12-04 14:00:00', $state['completed_at']);
        $row = $this->history($trip)[0];
        self::assertSame($operation === 'passenger_first' ? 'cancelled' : 'completed', $row['status']);
        self::assertSame($operation === 'passenger_first' ? 3000 : 0, $row['refund']);
        self::assertSame($operation === 'review' ? 1 : 0, $this->observer->fetchOne('SELECT COUNT(*) FROM review WHERE booking_id = ?', [$id]));
    }

    public static function orders(): iterable
    {
        yield 'first order' => [false];
        yield 'reverse order' => [true];
    }

    public static function beforeStart(): iterable
    {
        foreach (['book', 'driver'] as $operation) {
            yield "$operation first" => [$operation, false];
            yield "start before $operation" => [$operation, true];
        }
    }

    public static function duringCompletion(): iterable
    {
        foreach (['passenger_first', 'complete_first', 'review', 'complete_duplicate'] as $operation) {
            yield $operation => [$operation];
        }
    }

    private function race(array $first, array $second, string $expected, string $atFirst = self::FIRST, string $atSecond = self::SECOND): void
    {
        $before = $this->history($first[2]);
        [$hold] = $this->launch(...$first, time: $atFirst, pause: true);
        $hold->event('clock');
        [$other, $connection] = $this->launch(...$second, time: $atSecond);
        $this->awaitQuery($connection);
        self::assertSame($before, $this->history($first[2]));
        $hold->send($atFirst);
        $this->finish($hold, 'committed');
        $this->finish($other, $expected);
        self::evidence('serialized workflow', ['first' => $first[0], 'second' => $second[0], 'second_result' => $expected]);
    }

    private function paid(bool $intermediate = false): array
    {
        $f = $this->fixture(firstPrice: 7501);
        [$a, $b, $c] = $f['stops'];
        $id = $this->booking()->reserve($f['riders'][0], $f['trip'], $intermediate ? $b : $a, $intermediate ? $c : $b, 1)->getId();

        return [$f, $id];
    }

    private function startTrip(array $fixture): void
    {
        $this->clock->modify(self::DEPARTURE);
        $this->lifecycle()->start($fixture['driver'], $fixture['trip']);
    }

    private function assertCancellation(int $trip, string $reason, int $refund): void
    {
        $history = $this->history($trip);
        self::assertCount(1, $history);
        $row = $history[0];
        self::assertSame('cancelled', $row['status']);
        self::assertSame($reason, $row['cancellation_reason']);
        self::assertSame('2026-12-03 10:00:00', $row['cancelled_at']);
        self::assertSame($row['cancelled_at'], $row['refunded_at']);
        self::assertSame(7501, $row['amount']);
        self::assertSame($refund, $row['refund']);
        self::assertSame($refund === $row['amount'] ? 'refunded' : 'partially_refunded', $row['payment']);
        self::evidence('cancellation history', ['reason' => $reason, 'amount' => $row['amount'], 'refund' => $row['refund']]);
    }
}
