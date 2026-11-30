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
}
