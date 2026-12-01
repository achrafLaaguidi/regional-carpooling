<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class BookingReadRepository
{
    private const SELECT = <<<'SQL'
        SELECT b.id, b.reference, b.status, b.seat_count, b.total_price_cents, b.trip_id, b.passenger_id,
               b.cancellation_reason, t.status AS trip_status, t.driver_id,
               a.scheduled_departure_at AS departure, z.scheduled_arrival_at AS arrival,
               orig.name AS origin, dest.name AS destination,
               p.status AS payment_status, p.amount_cents, p.refunded_amount_cents, req.operation_id
        FROM booking b
        JOIN trip t ON t.id = b.trip_id
        JOIN trip_stop a ON a.id = b.boarding_stop_id
        JOIN trip_stop z ON z.id = b.alighting_stop_id
        JOIN city orig ON orig.id = a.city_id
        JOIN city dest ON dest.id = z.city_id
        LEFT JOIN payment p ON p.booking_id = b.id
        LEFT JOIN booking_request req ON req.booking_id = b.id
        SQL;

    public function __construct(private readonly Connection $db)
    {
    }

    public function forPassenger(int $actor, bool $history, int $offset): array
    {
        $condition = $history ? "b.status IN ('completed', 'cancelled')" : "b.status IN ('pending', 'confirmed')";

        return array_map(self::withUtcTimes(...), $this->db->fetchAllAssociative(
            self::SELECT." WHERE b.passenger_id = ? AND $condition ORDER BY b.id DESC LIMIT 21 OFFSET ".$offset,
            [$actor],
        ));
    }

    public function owned(int $id, int $actor): ?array
    {
        $row = $this->db->fetchAssociative(self::SELECT.' WHERE b.id = ? AND b.passenger_id = ?', [$id, $actor]);

        return $row === false ? null : self::withUtcTimes($row);
    }

    public function reviewTarget(int $id, int $actor): ?array
    {
        return $this->db->fetchAssociative(
            self::SELECT.' WHERE b.id = ? AND (b.passenger_id = ? OR t.driver_id = ?)',
            [$id, $actor, $actor],
        ) ?: null;
    }

    public function hasReview(int $id, int $actor): bool
    {
        return $this->db->fetchOne('SELECT id FROM review WHERE booking_id = ? AND author_id = ?', [$id, $actor]) !== false;
    }

    public function passengers(int $trip, int $driver, int $offset): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT b.id, b.status, b.seat_count, u.first_name, u.last_name, orig.name AS origin, dest.name AS destination,
                    EXISTS (SELECT 1 FROM review r WHERE r.booking_id = b.id AND r.author_id = t.driver_id) AS reviewed
             FROM booking b JOIN trip t ON t.id = b.trip_id JOIN app_user u ON u.id = b.passenger_id
             JOIN trip_stop a ON a.id = b.boarding_stop_id JOIN trip_stop z ON z.id = b.alighting_stop_id
             JOIN city orig ON orig.id = a.city_id JOIN city dest ON dest.id = z.city_id
             WHERE b.trip_id = ? AND t.driver_id = ? ORDER BY b.id DESC LIMIT 21 OFFSET ".$offset,
            [$trip, $driver],
        );
    }
    private static function withUtcTimes(array $row): array
    {
        foreach (['departure', 'arrival'] as $key) {
            $row[$key] = $row[$key] === null ? null : new DateTimeImmutable($row[$key], new DateTimeZone('UTC'));
        }

        return $row;
    }
}
