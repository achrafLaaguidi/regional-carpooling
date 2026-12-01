<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Enum\TripStatus;
use App\Repository\BookingRepository;
use App\Repository\TripRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

final class DomainSchemaTest extends MySqlTestCase
{
    public function testMigratedSchemaMatchesDoctrineAndEnforcesNamedChecks(): void
    {
        // The console event enables the MigrationsBundle filter for its own metadata table.
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        self::assertSame(0, $tester->run(['command' => 'doctrine:schema:validate']), $tester->getDisplay());
        $tables = $this->db->fetchAllKeyValue(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> 'doctrine_migration_versions' ORDER BY TABLE_NAME",
        );
        self::assertSame(array_fill_keys([
            'app_user', 'booking', 'booking_request', 'city', 'map_provider_quota', 'payment', 'review', 'trip', 'trip_segment', 'trip_stop', 'vehicle',
        ], 'InnoDB'), $tables);
        self::assertSame(3, (int) $this->db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions'));
        $checks = $this->db->fetchFirstColumn(
            "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'CHECK' AND ENFORCED = 'YES'
             ORDER BY CONSTRAINT_NAME",
        );
        self::assertSame([
            'chk_booking_distinct_stops', 'chk_booking_quantity_price', 'chk_booking_status', 'chk_booking_timestamps',
            'chk_city_coordinates', 'chk_payment_amount', 'chk_payment_status', 'chk_payment_timestamps',
            'chk_review_participants', 'chk_review_rating', 'chk_trip_capacity', 'chk_trip_segment_distinct_stops',
            'chk_trip_segment_value', 'chk_trip_status', 'chk_trip_stop_position', 'chk_trip_stop_schedule',
            'chk_trip_timestamps', 'chk_vehicle_capacity',
        ], $checks);
        self::assertSame(18, (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND DELETE_RULE IN ('RESTRICT', 'NO ACTION')",
        ));
        $indexes = $this->db->fetchAllKeyValue(
            "SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME IN (
                 'idx_booking_trip_status', 'idx_booking_passenger_status', 'idx_trip_driver_status',
                 'idx_trip_status', 'idx_stop_city_departure', 'uniq_stop_position'
             ) GROUP BY INDEX_NAME ORDER BY INDEX_NAME",
        );
        self::assertSame([
            'idx_booking_passenger_status' => 'passenger_id,status',
            'idx_booking_trip_status' => 'trip_id,status',
            'idx_stop_city_departure' => 'city_id,scheduled_departure_at',
            'idx_trip_driver_status' => 'driver_id,status',
            'idx_trip_status' => 'status',
            'uniq_stop_position' => 'trip_id,position',
        ], $indexes);
    }

    public function testPersistsAndReadsEnumsMoneyAndUtcThroughRepositories(): void
    {
        $this->loadDemo();
        $originalZone = date_default_timezone_get();
        date_default_timezone_set('America/Toronto');
        try {
            $booking = $this->em->getRepository(Booking::class)->findOneBy(['reference' => 'DEMO-004']);
            self::assertInstanceOf(Booking::class, $booking);
            self::assertSame(BookingStatus::CONFIRMED, $booking->getStatus());
            self::assertSame(14000, $booking->getTotalPriceCents());
            $departure = $booking->getBoardingStop()->getScheduledDepartureAt();
            self::assertInstanceOf(DateTimeImmutable::class, $departure);
            self::assertSame('UTC', $departure->getTimezone()->getName());
            $local = new DateTimeImmutable('2026-12-04 08:15:00', new DateTimeZone('Africa/Casablanca'));
            self::assertSame($local->getTimestamp(), $departure->getTimestamp());
            $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'voyageur01@example.test']);
            self::assertInstanceOf(User::class, $user);
            self::assertNotNull(password_get_info($user->getPassword())['algo']);
            $trips = self::getContainer()->get(TripRepository::class)->findByDriverAndStatus($user, TripStatus::PUBLISHED);
            self::assertSame([$booking->getTrip()->getId()], array_map(static fn (Trip $trip): ?int => $trip->getId(), $trips));
            $bookings = self::getContainer()->get(BookingRepository::class)
                ->findByPassengerAndStatus($booking->getPassenger(), BookingStatus::CONFIRMED);
            self::assertSame([$booking->getId()], array_map(static fn (Booking $booking): ?int => $booking->getId(), $bookings));
        } finally {
            date_default_timezone_set($originalZone);
        }
    }

    #[DataProvider('invalidStatements')]
    public function testMySqlRejectsInvalidWrite(string $statement, int $errorCode): void
    {
        $this->loadDemo();
        try {
            $this->db->executeStatement($statement);
            self::fail('MySQL accepted an invalid write.');
        } catch (DriverException $error) {
            self::assertSame($errorCode, (int) $error->getCode());
            self::assertTrue($this->db->isTransactionActive());
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function invalidStatements(): iterable
    {
        yield 'email' => ["UPDATE app_user SET email = 'voyageur01@example.test' WHERE email = 'voyageur02@example.test'", 1062];
        yield 'stop position' => ['UPDATE trip_stop SET position = 0 WHERE position = 1 ORDER BY id LIMIT 1', 1062];
        yield 'booking reference' => ["UPDATE booking SET reference = 'DEMO-001' WHERE reference = 'DEMO-002'", 1062];
        yield 'payment per booking' => [
            "INSERT INTO payment (booking_id, amount_cents, refunded_amount_cents, status, simulated_reference, created_at)
             SELECT id, total_price_cents, 0, 'pending', 'SIM-DUPLICATE', created_at FROM booking WHERE reference='DEMO-001'",
            1062,
        ];
        yield 'review per participant' => [
            'INSERT INTO review (booking_id, author_id, recipient_id, rating, created_at)
             SELECT booking_id, author_id, recipient_id, rating, created_at FROM review ORDER BY id LIMIT 1',
            1062,
        ];
        yield 'missing FK target' => ["UPDATE booking SET passenger_id = 0 WHERE reference = 'DEMO-001'", 1452];
        yield 'vehicle capacity' => ['UPDATE vehicle SET passenger_capacity = 0 ORDER BY id LIMIT 1', 3819];
        yield 'trip capacity' => ['UPDATE trip SET seat_capacity = 0 ORDER BY id LIMIT 1', 3819];
        yield 'stop position negative' => ['UPDATE trip_stop SET position = -1 ORDER BY id LIMIT 1', 3819];
        yield 'seat count' => ["UPDATE booking SET seat_count = 0 WHERE reference = 'DEMO-001'", 3819];
        yield 'invalid snapshot total' => ["UPDATE booking SET total_price_cents = 1 WHERE reference = 'DEMO-001'", 3819];
        yield 'enum spelling' => ["UPDATE booking SET status = 'CONFIRMED' WHERE reference = 'DEMO-001'", 3819];
        yield 'refund exceeds amount' => [
            "UPDATE payment SET refunded_amount_cents = amount_cents + 1 WHERE simulated_reference = 'SIM-DEMO-001'",
            3819,
        ];
        yield 'review rating' => ['UPDATE review SET rating = 6 ORDER BY id LIMIT 1', 3819];
        yield 'same endpoints' => ["UPDATE booking SET alighting_stop_id = boarding_stop_id WHERE reference = 'DEMO-001'", 3819];
        yield 'same review participants' => ['UPDATE review SET recipient_id = author_id ORDER BY id LIMIT 1', 3819];
        yield 'vehicle history' => ['DELETE FROM vehicle ORDER BY id LIMIT 1', 1451];
        yield 'booking history' => ["DELETE FROM booking WHERE reference = 'DEMO-008'", 1451];
    }
}
