<?php

declare(strict_types=1);

namespace App\Domain;

use App\Enum\{BookingStatus, BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use DateTimeImmutable;

final class CancellationPolicy
{
    public static function passengerRefund(int $paidCents, ?DateTimeImmutable $boarding, DateTimeImmutable $at): int
    {
        Money::ensureValid($paidCents);
        if ($boarding === null || $at >= $boarding) {
            throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED);
        }

        return $boarding->getTimestamp() - $at->getTimestamp() >= 86_400
            ? $paidCents
            : intdiv($paidCents, 2);
    }

    public static function refundForBooking(
        BookingStatus $booking, TripStatus $trip, int $paidCents, ?DateTimeImmutable $boarding, DateTimeImmutable $at,
    ): int {
        if ($booking !== BookingStatus::CONFIRMED || !in_array($trip, [TripStatus::PUBLISHED, TripStatus::IN_PROGRESS], true)) {
            throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED);
        }

        return self::passengerRefund($paidCents, $boarding, $at);
    }

    public static function assertDriverMayCancel(TripStatus $status, ?DateTimeImmutable $departure, DateTimeImmutable $at): void
    {
        if ($status === TripStatus::DRAFT) {
            return; // Preserve the existing draft lifecycle; there is no published departure.
        }
        if ($status !== TripStatus::PUBLISHED || $departure === null || $at >= $departure) {
            throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED);
        }
    }

    public static function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason, 'UTF-8') > 255) {
            throw new BusinessRuleViolation(BusinessError::CANCELLATION_NOT_ALLOWED);
        }

        return $reason;
    }
}
