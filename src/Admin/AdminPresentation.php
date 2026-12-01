<?php

declare(strict_types=1);

namespace App\Admin;

use App\Enum\{BookingStatus, PaymentStatus, TripStatus};
use BackedEnum;

final class AdminPresentation
{
    /** @return array<string, BackedEnum> */
    public static function choices(string $enum): array
    {
        return array_column(array_map(static fn (BackedEnum $case) => [self::status($case), $case], $enum::cases()), 1, 0);
    }

    public static function status(BackedEnum $status): string
    {
        return match ($status) {
            TripStatus::DRAFT => 'Brouillon',
            TripStatus::PUBLISHED => 'Publié',
            TripStatus::IN_PROGRESS => 'En cours',
            TripStatus::COMPLETED, BookingStatus::COMPLETED => 'Terminé',
            TripStatus::CANCELLED, BookingStatus::CANCELLED => 'Annulé',
            BookingStatus::CONFIRMED => 'Confirmée',
            BookingStatus::PENDING, PaymentStatus::PENDING => 'En attente',
            PaymentStatus::PAID => 'Payé',
            PaymentStatus::FAILED => 'Échec',
            PaymentStatus::PARTIALLY_REFUNDED => 'Partiellement remboursé',
            PaymentStatus::REFUNDED => 'Remboursé',
            default => throw new \LogicException('Unknown administrative status.'),
        };
    }

    public static function money(int $cents): string
    {
        return sprintf('%d,%02d MAD', intdiv($cents, 100), $cents % 100);
    }
}
