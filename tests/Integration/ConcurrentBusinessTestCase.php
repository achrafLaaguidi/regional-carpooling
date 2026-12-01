<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\PhpWorker;

abstract class ConcurrentBusinessTestCase extends CommittedBusinessTestCase
{
    private const DEFAULT_TIME = '2026-12-03T10:00:00Z';

    /** @var list<PhpWorker> */
    private array $workers = [];
    private array $connections = [];
    private int $deadline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->deadline = hrtime(true) + 40_000_000_000;
        $this->connections[] = (int) $this->observer->fetchOne('SELECT CONNECTION_ID()');
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->workers as $worker) {
                $worker->close();
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @return array{PhpWorker, int} */
    protected function launch(
        string $operation,
        int $actor,
        int $trip,
        array $args = [],
        string $time = self::DEFAULT_TIME,
        bool $pause = false,
        bool $gate = false,
        int $timeout = 10,
    ): array {
        $options = [$operation, $actor, $trip, $args, $time, $pause, $gate, $timeout];
        $this->workers[] = $worker = new PhpWorker('workflow', [json_encode($options, JSON_THROW_ON_ERROR)], $this->deadline);
        $event = $worker->event('starting');
        self::assertSame('REPEATABLE-READ', $event['isolation']);
        self::assertSame(PHP_VERSION, $event['php'], 'Worker PHP must match the coordinator.');
        self::assertNotContains($event['connection'], $this->connections);
        $this->connections[] = $event['connection'];

        return [$worker, $event['connection']];
    }

    protected function finish(PhpWorker $worker, ?string $status = null): array
    {
        $result = $worker->event('result');
        $worker->finish();
        self::assertFalse($result['active']);
        self::assertTrue($result['timeout_restored']);
        self::assertSame('REPEATABLE-READ', $result['isolation']);
        if ($status !== null) {
            self::assertSame($status, $result['status']);
        }

        return $result;
    }

    protected function awaitQuery(int $connection, string $query = 'SELECT id FROM trip WHERE id =', string $suffix = 'FOR UPDATE'): void
    {
        $deadline = hrtime(true) + 5_000_000_000;
        do {
            foreach ($this->observer->fetchAllAssociative('SHOW FULL PROCESSLIST') as $row) {
                if ((int) $row['Id'] === $connection && str_contains((string) $row['Info'], $query)
                    && str_contains((string) $row['Info'], $suffix)
                ) {
                    return;
                }
            }
            usleep(10_000);
        } while (hrtime(true) < $deadline);
        self::fail('Worker never entered the conflicting row-lock query.');
    }

    protected function history(int $trip): array
    {
        return $this->observer->fetchAllAssociative(
            'SELECT b.id, b.status, b.confirmed_at, b.completed_at, b.cancelled_at, b.cancellation_reason,
                    b.seat_count AS seats, a.position AS `from`, z.position AS `to`,
                    b.total_price_cents AS total, p.status AS payment, p.amount_cents AS amount,
                    p.refunded_amount_cents AS refund, p.refunded_at
               FROM booking b JOIN trip_stop a ON a.id = b.boarding_stop_id JOIN trip_stop z ON z.id = b.alighting_stop_id
               LEFT JOIN payment p ON p.booking_id = b.id WHERE b.trip_id = ? ORDER BY b.id',
            [$trip],
        );
    }

    protected function tripState(int $trip): array
    {
        return $this->observer->fetchAssociative('SELECT status, itinerary_locked_at, cancelled_at, completed_at FROM trip WHERE id = ?', [$trip]);
    }

    protected static function evidence(string $message, array $values): void
    {
        if (getenv('CARPOOL_CONCURRENCY_EVIDENCE') === '1') {
            fwrite(STDERR, $message.': '.json_encode($values, JSON_THROW_ON_ERROR)."\n");
        }
    }
}
