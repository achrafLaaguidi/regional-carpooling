<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\BusinessError;
use App\Service\PaymentSimulator;
use PHPUnit\Framework\Attributes\DataProvider;

final class BookingIdempotencyTest extends ConcurrentBusinessTestCase
{
    private const KEY = '11111111-1111-4111-8111-111111111111';
    private const OTHER = '22222222-2222-4222-8222-222222222222';

    public function testSequentialReplayAfterCancellationAndIndependentKeysAndPassengers(): void
    {
        $f = $this->fixture(capacity: 3);
        [$a, $b] = $f['stops'];
        [$one, $two] = $f['riders'];
        $trip = $f['trip'];
        $reserve = $this->booking();
        $id = $reserve->reserve($one, $trip, $a, $b, 1, self::KEY)->getId();
        $this->cancellations()->cancelPassengerBooking($one, $id, 'Annulation de test');
        self::assertSame($id, $reserve->reserve($one, $trip, $a, $b, 1, self::KEY)->getId());
        $this->rejects(BusinessError::IDEMPOTENCY_CONFLICT, fn () => $reserve->reserve($one, $trip, $a, $b, 2, self::KEY));
        $samePassenger = $reserve->reserve($one, $trip, $a, $b, 1, self::OTHER)->getId();
        $differentPassenger = $reserve->reserve($two, $trip, $a, $b, 1, self::KEY)->getId();
        self::assertCount(3, array_unique([$id, $samePassenger, $differentPassenger]));
        self::assertSame(['refunded', 'paid', 'paid'], array_column($this->history($trip), 'payment'));
    }

    #[DataProvider('races')]
    public function testConcurrentRequestsSerializeBeforeLockingEitherTrip(bool $sameTrip): void
    {
        $f = $this->fixture(capacity: 1);
        $other = $sameTrip ? $f : $this->fixture(capacity: 1);
        $passenger = $f['riders'][0];
        [$first] = $this->launch('book_request', $passenger, $f['trip'], [...array_slice($f['stops'], 0, 2), 1, self::KEY], pause: true);
        $first->event('clock');
        [$second, $conn] = $this->launch('book_request', $passenger, $other['trip'], [...array_slice($other['stops'], 0, 2), 1, self::KEY]);
        $this->awaitQuery($conn, 'INSERT INTO booking_request', 'DUPLICATE KEY');
        self::assertSame([], $this->history($f['trip']));
        $first->send('2026-12-03T10:00:00Z');
        $winner = $this->finish($first, 'committed');
        $secondResult = $this->finish($second, $sameTrip ? 'committed' : 'idempotency_conflict');
        if ($sameTrip) {
            self::assertSame($winner['id'], $secondResult['id']);
        } else {
            self::assertSame([], $this->history($other['trip']));
        }
        self::assertSame([$winner['id']], array_column($this->history($f['trip']), 'id'));
        self::assertSame(['paid'], array_column($this->history($f['trip']), 'payment'));
        self::assertSame($winner['id'], $this->observer->fetchOne('SELECT booking_id FROM booking_request WHERE passenger_id = ? AND operation_id = ?', [$passenger, self::KEY]));
    }

    public static function races(): iterable
    {
        yield 'identical retry' => [true];
        yield 'same identifier on another trip' => [false];
    }

    public function testDeclinedPaymentDoesNotConsumeKeyOrCapacity(): void
    {
        $f = $this->fixture(capacity: 1);
        [$a, $b] = $f['stops'];
        $args = [$f['riders'][0], $f['trip'], $a, $b, 1, self::KEY];
        $decline = new class implements PaymentSimulator {
            public function approve(int $amountCents): bool
            {
                return false;
            }
        };
        $this->rejects(BusinessError::PAYMENT_DECLINED, fn () => $this->booking($decline)->reserve(...$args));
        self::assertSame(0, $this->observer->fetchOne('SELECT COUNT(*) FROM booking_request WHERE passenger_id = ?', [$args[0]]));
        self::assertSame([], $this->history($f['trip']));
        self::assertNull($this->tripState($f['trip'])['itinerary_locked_at']);
        $id = $this->booking()->reserve(...$args)->getId();
        self::assertSame([$id], array_column($this->history($f['trip']), 'id'));
        self::assertSame(['paid'], array_column($this->history($f['trip']), 'payment'));
    }
}
