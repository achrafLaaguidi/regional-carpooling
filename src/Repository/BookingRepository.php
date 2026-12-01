<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Exception\InconsistentTripData;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Booking> */
final class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    /** @return list<Booking> */
    public function findByPassengerAndStatus(User $passenger, BookingStatus $status): array
    {
        return $this->findBy(['passenger' => $passenger, 'status' => $status->value], ['id' => 'DESC']);
    }

    public function tripIdFor(int $bookingId): ?int
    {
        $value = $this->getEntityManager()->getConnection()->fetchOne('SELECT trip_id FROM booking WHERE id = ?', [$bookingId]);

        return $value === false ? null : (int) $value;
    }

    /**
     * Aggregate confirmed intervals, not individual bookings. The trip/status index
     * limits the search; include malformed references so they cannot be ignored.
     *
     * @return iterable<array{from: int, to: int, seats: int}>
     */
    public function confirmedIntervals(int $tripId, int $start, int $end): iterable
    {
        $sql = <<<'SQL'
            SELECT boarding.position AS first_pos, alighting.position AS last_pos,
                   boarding.trip_id AS first_trip, alighting.trip_id AS last_trip, SUM(b.seat_count) AS seats
              FROM booking b
              JOIN trip_stop boarding ON boarding.id = b.boarding_stop_id
              JOIN trip_stop alighting ON alighting.id = b.alighting_stop_id
             WHERE b.trip_id = ? AND b.status = ?
               AND ((boarding.position < ? AND alighting.position > ?)
                    OR boarding.trip_id <> b.trip_id OR alighting.trip_id <> b.trip_id
                    OR boarding.position >= alighting.position)
             GROUP BY boarding.position, alighting.position, boarding.trip_id, alighting.trip_id
            SQL;
        $rows = $this->getEntityManager()->getConnection()->iterateAssociative(
            $sql, [$tripId, BookingStatus::CONFIRMED->value, $end, $start],
        );
        foreach ($rows as $row) {
            $seats = filter_var($row['seats'], FILTER_VALIDATE_INT);
            if ((int) $row['first_trip'] !== $tripId || (int) $row['last_trip'] !== $tripId || $seats === false) {
                throw new InconsistentTripData('A confirmed booking has inconsistent references or quantity.');
            }
            yield ['from' => (int) $row['first_pos'], 'to' => (int) $row['last_pos'], 'seats' => $seats];
        }
    }

    /** @param list<int> $ids
     * @return array<int, list<array{from: int, to: int, seats: int}>>
     */
    public function confirmedIntervalsForTrips(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->getEntityManager()->getConnection()->iterateAssociative(
            'SELECT b.trip_id, a.trip_id AS from_trip, z.trip_id AS to_trip, a.position AS from_pos,
                    z.position AS to_pos, SUM(b.seat_count) AS seats
             FROM booking b JOIN trip_stop a ON a.id = b.boarding_stop_id JOIN trip_stop z ON z.id = b.alighting_stop_id
             WHERE b.trip_id IN (?) AND b.status = ?
             GROUP BY b.trip_id, a.trip_id, z.trip_id, a.position, z.position',
            [$ids, BookingStatus::CONFIRMED->value],
            [ArrayParameterType::INTEGER, \Doctrine\DBAL\ParameterType::STRING],
        );
        $intervals = [];
        foreach ($rows as $row) {
            $seats = filter_var($row['seats'], FILTER_VALIDATE_INT);
            if ($row['trip_id'] !== $row['from_trip'] || $row['trip_id'] !== $row['to_trip'] || $seats === false) {
                throw new InconsistentTripData('A confirmed booking has inconsistent references or quantity.');
            }
            $intervals[$row['trip_id']][] = ['from' => (int) $row['from_pos'], 'to' => (int) $row['to_pos'], 'seats' => $seats];
        }

        return $intervals;
    }

    /** @return list<Booking> */
    public function forTripInStatuses(int $tripId, BookingStatus ...$statuses): array
    {
        return $this->findBy(
            ['trip' => $tripId, 'status' => array_map(static fn (BookingStatus $status) => $status->value, $statuses)],
            ['id' => 'ASC'],
        );
    }
}
