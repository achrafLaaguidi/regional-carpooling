<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\CancellationPolicy;
use App\Enum\{BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class CancellationPolicyTest extends TestCase
{
    #[DataProvider('passengerBoundaries')]
    public function testPassengerRefundUsesElapsedSeconds(int $seconds, ?int $refund): void
    {
        $boarding = new DateTimeImmutable('2026-12-04T11:00:00Z');
        $clock = new MockClock($boarding->setTimestamp($boarding->getTimestamp() - $seconds)->setTimezone(new DateTimeZone('Africa/Casablanca')));
        if ($refund === null) {
            $this->expectException(BusinessRuleViolation::class);
            $this->expectExceptionMessage(BusinessError::CANCELLATION_NOT_ALLOWED->value);
        }
        $actual = CancellationPolicy::passengerRefund(10001, $boarding, $clock->now());
        self::assertSame($refund, $actual);
    }

    public static function passengerBoundaries(): iterable
    {
        yield 'more than 24h' => [86401, 10001];
        yield 'exactly 24h' => [86400, 10001];
        yield '23h59m59s rounds down' => [86399, 5000];
        yield 'one second' => [1, 5000];
        yield 'at boarding' => [0, null];
        yield 'after boarding' => [-1, null];
    }

    #[DataProvider('driverBoundaries')]
    public function testDriverDeadlineIsInitialDeparture(TripStatus $status, int $seconds, bool $allowed): void
    {
        $departure = new DateTimeImmutable('2026-12-04T08:00:00Z');
        $clock = new MockClock($departure->setTimestamp($departure->getTimestamp() - $seconds));
        if (!$allowed) {
            $this->expectException(BusinessRuleViolation::class);
        }
        CancellationPolicy::assertDriverMayCancel($status, $departure, $clock->now());
        self::assertTrue($allowed);
    }

    public static function driverBoundaries(): iterable
    {
        yield [TripStatus::PUBLISHED, 1, true];
        yield [TripStatus::PUBLISHED, 0, false];
        yield [TripStatus::PUBLISHED, -1, false];
        yield [TripStatus::IN_PROGRESS, 0, false];
        yield [TripStatus::COMPLETED, -1, false];
        yield [TripStatus::CANCELLED, 1, false];
        yield [TripStatus::DRAFT, -1, true];
    }

    public function testZeroRefundCreatesNoValue(): void
    {
        $at = new DateTimeImmutable('2026-12-04T10:59:59Z');
        self::assertSame(0, CancellationPolicy::passengerRefund(1, $at->modify('+1 second'), $at));
        self::assertSame(0, CancellationPolicy::passengerRefund(0, $at->modify('+1 day'), $at));
    }
}
