<?php

declare(strict_types=1);

namespace App\Tests\Integration;

final class DatabaseIntegrityAuditTest extends MySqlTestCase
{
    public function testReadOnlyIntegrityAuditOfIsolatedDemonstrationData(): void
    {
        // The fixture only loads on an empty test schema; the parent rolls it back.
        $this->loadDemo();
        self::assertSame(11, $this->db->fetchOne('SELECT COUNT(*) FROM booking'));
        self::assertSame(11, $this->db->fetchOne('SELECT COUNT(*) FROM payment'));
        self::assertSame(2, $this->db->fetchOne('SELECT COUNT(*) FROM review'));
        $anomalies = [];
        foreach (self::queries() as $invariant => $query) {
            $anomalies[$invariant] = $this->db->fetchFirstColumn($query);
        }
        self::assertSame(array_fill_keys(array_keys(self::queries()), []), $anomalies);
        self::assertSame(['CHECK' => 18, 'FOREIGN KEY' => 18, 'UNIQUE' => 12], $this->db->fetchAllKeyValue(
            "SELECT constraint_type, COUNT(*) FROM information_schema.table_constraints
              WHERE table_schema = DATABASE() AND constraint_type IN ('CHECK', 'FOREIGN KEY', 'UNIQUE')
              GROUP BY constraint_type ORDER BY constraint_type",
        ));
    }

    /** @return array<string, string> Each SELECT returns only IDs in violation, not business data. */
    private static function queries(): array
    {
        return [
            'booking_stop_trip_or_order' => <<<'SQL'
                SELECT b.id FROM booking b JOIN trip_stop a ON a.id = b.boarding_stop_id
                    JOIN trip_stop z ON z.id = b.alighting_stop_id
                WHERE a.trip_id <> b.trip_id OR z.trip_id <> b.trip_id OR a.position >= z.position
                SQL,
            'segment_stop_trip_or_order' => <<<'SQL'
                SELECT s.id FROM trip_segment s JOIN trip_stop a ON a.id = s.from_stop_id
                    JOIN trip_stop z ON z.id = s.to_stop_id
                WHERE a.trip_id <> s.trip_id OR z.trip_id <> s.trip_id OR z.position <> a.position + 1
                SQL,
            'overcapacity' => <<<'SQL'
                SELECT s.id FROM trip_segment s JOIN trip t ON t.id = s.trip_id
                    JOIN trip_stop a ON a.id = s.from_stop_id
                    JOIN booking b ON b.trip_id = t.id
                    JOIN trip_stop ba ON ba.id = b.boarding_stop_id
                    JOIN trip_stop bz ON bz.id = b.alighting_stop_id
                WHERE b.status = 'confirmed' AND a.position >= ba.position AND a.position < bz.position
                GROUP BY s.id, t.seat_capacity HAVING SUM(b.seat_count) > t.seat_capacity
                SQL,
            'paid_active_or_completed' => <<<'SQL'
                SELECT b.id FROM booking b LEFT JOIN payment p ON p.booking_id = b.id
                WHERE b.status IN ('confirmed', 'completed')
                    AND (p.id IS NULL OR p.status <> 'paid' OR p.paid_at IS NULL OR p.refunded_amount_cents <> 0)
                SQL,
            'payment_snapshot_or_refund_bounds' => <<<'SQL'
                SELECT p.id FROM payment p JOIN booking b ON p.booking_id = b.id
                WHERE p.amount_cents <> b.total_price_cents OR p.refunded_amount_cents < 0
                    OR p.refunded_amount_cents > p.amount_cents
                SQL,
            'cancellation_financial_state' => <<<'SQL'
                SELECT b.id FROM booking b LEFT JOIN payment p ON p.booking_id = b.id
                WHERE b.status = 'cancelled' AND (
                    b.cancelled_at IS NULL OR b.cancellation_reason IS NULL
                    OR (b.confirmed_at IS NOT NULL AND (p.id IS NULL OR p.status IN ('pending', 'failed')))
                    OR (p.status = 'paid' AND (p.amount_cents > 1 OR p.refunded_amount_cents <> 0))
                    OR (p.status = 'refunded' AND (p.refunded_amount_cents <> p.amount_cents OR p.refunded_amount_cents <= 0))
                    OR (p.status = 'partially_refunded' AND
                        (p.refunded_amount_cents <= 0 OR p.refunded_amount_cents >= p.amount_cents))
                    OR (p.status IN ('refunded', 'partially_refunded') AND
                        (p.refunded_at IS NULL OR p.refunded_at < b.cancelled_at))
                )
                SQL,
            'completed_trip' => <<<'SQL'
                SELECT b.id FROM booking b JOIN trip t ON t.id = b.trip_id
                WHERE b.status = 'completed' AND (t.status <> 'completed' OR b.completed_at < t.completed_at)
                SQL,
            'review_eligibility_and_participants' => <<<'SQL'
                SELECT r.id FROM review r JOIN booking b ON b.id = r.booking_id JOIN trip t ON t.id = b.trip_id
                WHERE b.status <> 'completed' OR t.status <> 'completed' OR r.created_at < b.completed_at
                    OR NOT ((r.author_id = b.passenger_id AND r.recipient_id = t.driver_id) OR
                            (r.author_id = t.driver_id AND r.recipient_id = b.passenger_id))
                SQL,
            'permanent_itinerary_lock' => <<<'SQL'
                SELECT b.id FROM booking b JOIN trip t ON t.id = b.trip_id
                WHERE b.confirmed_at IS NOT NULL AND
                    (t.itinerary_locked_at IS NULL OR t.itinerary_locked_at > b.confirmed_at)
                SQL,
        ];
    }
}
