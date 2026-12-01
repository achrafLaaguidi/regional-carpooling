<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Trip;
use App\Entity\User;
use App\Enum\TripStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Trip> */
final class TripRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trip::class);
    }

    /** @return list<Trip> */
    public function findByDriverAndStatus(User $driver, TripStatus $status): array
    {
        return $this->findBy(['driver' => $driver, 'status' => $status->value], ['id' => 'DESC']);
    }

    /** @return list<array{id: int, boarding: int, alighting: int, departure: string}> */
    public function searchCandidates(int $from, int $to, string $start, string $end, string $now, int $seats, ?array $after): array
    {
        $sql = <<<'SQL'
            SELECT board.trip_id AS id, board.id AS boarding, alight.id AS alighting, board.scheduled_departure_at AS departure
            FROM trip_stop board
            JOIN trip_stop alight ON alight.trip_id = board.trip_id AND alight.city_id = ? AND alight.position > board.position
            JOIN trip t ON t.id = board.trip_id AND t.status = 'published' AND t.seat_capacity >= ?
            JOIN trip_stop origin ON origin.trip_id = t.id AND origin.position = 0 AND origin.scheduled_departure_at > ?
            WHERE board.city_id = ? AND board.scheduled_departure_at >= ? AND board.scheduled_departure_at < ?
            SQL;
        $args = [$to, $seats, $now, $from, $start, $end];
        if ($after !== null) {
            $sql .= ' AND (board.scheduled_departure_at > ? OR (board.scheduled_departure_at = ? AND t.id > ?))';
            array_push($args, $after[0], $after[0], $after[1]);
        }

        return $this->getEntityManager()->getConnection()->fetchAllAssociative(
            $sql.' ORDER BY board.scheduled_departure_at, t.id LIMIT 40',
            $args,
        );
    }

    /**
     * @param list<int> $ids
     * @return array<int, Trip>
     */
    public function withItineraries(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $trips = $this->createQueryBuilder('t', 't.id')
            ->addSelect('driver', 'vehicle', 'stop', 'city')
            ->join('t.driver', 'driver')->join('t.vehicle', 'vehicle')
            ->leftJoin('t.stops', 'stop')->leftJoin('stop.city', 'city')
            ->where('t.id IN (:ids)')->setParameter('ids', $ids)
            ->orderBy('stop.position', 'ASC')->getQuery()->getResult();

        // A second fetch join avoids multiplying all stops by all segments.
        $this->createQueryBuilder('t')->addSelect('segment')
            ->leftJoin('t.segments', 'segment')->where('t.id IN (:ids)')
            ->setParameter('ids', $ids)->getQuery()->getResult();

        return $trips;
    }

    /** @return list<Trip> */
    public function forDriver(int $driver, bool $history, int $offset): array
    {
        $ids = $this->createQueryBuilder('t')->select('t.id')
            ->where('IDENTITY(t.driver) = :driver AND t.status IN (:states)')
            ->setParameter('driver', $driver)
            ->setParameter('states', $history ? ['completed', 'cancelled'] : ['draft', 'published', 'in_progress'])
            ->orderBy('t.id', 'DESC')->setFirstResult($offset)->setMaxResults(21)
            ->getQuery()->getSingleColumnResult();
        $trips = $this->withItineraries($ids);

        return array_map(static fn (int $id): Trip => $trips[$id], $ids);
    }
}
