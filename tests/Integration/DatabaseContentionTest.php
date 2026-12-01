<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Exception\{DeadlockException, LockWaitTimeoutException};
use PHPUnit\Framework\Attributes\{DataProvider, Group};

#[Group('concurrency')]
final class DatabaseContentionTest extends ConcurrentBusinessTestCase
{
    public function testRealReservationLockTimeoutRollsBackAndRecovers(): void
    {
        $f = $this->fixture(capacity: 1);
        $args = [...array_slice($f['stops'], 0, 2), 1];
        $this->observer->beginTransaction();
        try {
            $this->lockTrip($f['trip']);
            [$worker, $connection] = $this->launch('book', $f['riders'][0], $f['trip'], $args, timeout: 2);
            $this->awaitQuery($connection);
            $result = $this->finish($worker, 'temporary_conflict');
            self::assertSame(LockWaitTimeoutException::class, $result['cause']);
        } finally {
            $this->observer->rollBack();
        }
        $this->assertUnchangedAndRecover($f, $args);
        self::evidence('contention', ['cause' => $result['cause'], 'session_timeout_seconds' => 2, 'recovered' => true]);
    }

    public function testRealDeadlockInsidePaymentSimulationRollsBackAndRecovers(): void
    {
        $f = $this->fixture(capacity: 1);
        self::assertSame(1, $this->observer->fetchOne('SELECT @@innodb_deadlock_detect'));
        $args = [...array_slice($f['stops'], 0, 2), 1];
        [$probe, $blocker, $extra] = $f['cities'];
        $other = $this->fixture();
        $this->observer->beginTransaction();
        try {
            // InnoDB chooses a smaller victim. This side has more changed rows;
            // the reservation worker has changed just the city probe.
            foreach ([$blocker, $extra, ...$other['cities']] as $id) {
                $this->observer->update('city', ['name' => 'Uncommitted blocker'], ['id' => $id]);
            }
            [$worker, $connection] = $this->launch('deadlock_booking', $f['riders'][0], $f['trip'], [...$args, $probe, $blocker]);
            self::assertSame(1, $worker->event('deadlock_probe')['calls']);
            $this->awaitQuery($connection, 'SELECT id FROM city WHERE id =');
            // Cycle: worker owns probe -> waits for blocker; observer owns blocker -> waits for probe.
            self::assertSame($probe, $this->observer->fetchOne('SELECT id FROM city WHERE id = ? FOR UPDATE', [$probe]));
            $result = $this->finish($worker, 'temporary_conflict');
            self::assertSame(DeadlockException::class, $result['cause']);
        } finally {
            $this->observer->rollBack();
        }
        self::assertSame('Agadir', $this->observer->fetchOne('SELECT name FROM city WHERE id = ?', [$probe]));
        self::assertSame('Marrakech', $this->observer->fetchOne('SELECT name FROM city WHERE id = ?', [$blocker]));
        $this->assertUnchangedAndRecover($f, $args);
        self::evidence('contention', ['cause' => $result['cause'], 'simulator_calls' => 1, 'recovered' => true]);
    }

    #[DataProvider('clockCases')]
    public function testDecisionUsesTimeAfterTripLock(
        string $operation,
        string $initial,
        string $decision,
        string $expected,
    ): void {
        $f = $this->fixture(firstPrice: 7501, secondPrice: 7501);
        $trip = $f['trip'];
        $actor = $operation === 'driver' ? $f['driver'] : $f['riders'][0];
        $reservation = [...array_slice($f['stops'], 0, 2), 1];
        if ($operation === 'passenger') {
            $duringTrip = $expected !== 'committed';
            if ($duringTrip) {
                [, $b, $c] = $f['stops'];
                $reservation = [$b, $c, 1];
            }
            $args = [$this->booking()->reserve($actor, $trip, ...$reservation)->getId(), 'Attente passager'];
            if ($duringTrip) {
                $this->clock->modify('2026-12-04T08:00:00Z');
                $this->lifecycle()->start($f['driver'], $trip);
            }
        } else {
            $args = $operation === 'book' ? $reservation : ['Attente conducteur'];
        }
        $before = $this->history($trip);
        $state = $this->tripState($trip);
        $this->observer->beginTransaction();
        try {
            $this->lockTrip($trip);
            [$worker, $connection] = $this->launch($operation, $actor, $trip, $args, $initial, pause: true);
            $this->awaitQuery($connection);
            // Queue a timestamp only once MySQL has observed the blocked query.
            // A clock read made too early would block on the pipe before reaching SQL.
            $worker->send($decision);
        } finally {
            $this->observer->rollBack();
        }
        self::assertSame($initial, $worker->event('clock')['initial']);
        $result = $this->finish($worker, $expected);
        if ($expected === 'committed') {
            self::assertSame(3750, $result['refund']);
            $after = $this->history($trip)[0];
            self::assertSame(['cancelled', 'partially_refunded', 3750, '2026-12-03 08:00:01'], [
                $after['status'], $after['payment'], $after['refund'], $after['cancelled_at'],
            ]);
        } else {
            self::assertSame($before, $this->history($trip));
        }
        self::assertSame($state, $this->tripState($trip));
        self::evidence('deadline under contention', ['operation' => $operation, 'initial' => $initial, 'decision' => $decision, 'status' => $expected, 'refund' => $result['refund'] ?? null]);
    }

    public static function clockCases(): iterable
    {
        foreach (['book', 'driver'] as $operation) {
            yield $operation => [$operation, '2026-12-04T07:59:59Z', '2026-12-04T08:00:00Z',
                $operation === 'book' ? 'booking_not_allowed' : 'cancellation_not_allowed'];
        }
        yield 'intermediate passenger' => ['passenger', '2026-12-04T10:59:59Z', '2026-12-04T11:00:00Z', 'cancellation_not_allowed'];
        yield 'refund rate' => ['passenger', '2026-12-03T08:00:00Z', '2026-12-03T08:00:01Z', 'committed'];
    }

    private function lockTrip(int $id): void
    {
        self::assertSame($id, $this->observer->fetchOne('SELECT id FROM trip WHERE id = ? FOR UPDATE', [$id]));
    }

    private function assertUnchangedAndRecover(array $fixture, array $args): void
    {
        $trip = $fixture['trip'];
        self::assertSame([], $this->history($trip));
        self::assertNull($this->tripState($trip)['itinerary_locked_at']);
        [$retry] = $this->launch('book', $fixture['riders'][0], $trip, $args);
        $this->finish($retry, 'committed');
        $history = $this->history($trip);
        self::assertCount(1, $history);
        self::assertSame(['confirmed', 'paid', 7500, 7500], [$history[0]['status'], $history[0]['payment'], $history[0]['total'], $history[0]['amount']]);
    }
}
