<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\Trip;
use App\Enum\TripStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class DraftWriter
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function assertEditable(Trip $trip): void
    {
        if ($trip->getStatus() !== TripStatus::DRAFT || $trip->getItineraryLockedAt() !== null) {
            throw new AccessDeniedException('Seul un brouillon non verrouillé peut être modifié.');
        }
    }

    /** @param callable(Trip): void $operation */
    public function write(Trip $trip, callable $operation): void
    {
        $db = $this->em->getConnection();
        if ($db->isTransactionActive()) {
            throw new \LogicException('A draft mutation must own its transaction.');
        }
        $db->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->em->wrapInTransaction(function () use ($db, $trip, $operation): void {
            // Read authoritative state, never decide from a previously hydrated object.
            $row = $db->fetchAssociative('SELECT status, itinerary_locked_at FROM trip WHERE id = ? FOR UPDATE', [$trip->getId()]);
            if ($row === false || $row['status'] !== TripStatus::DRAFT->value || $row['itinerary_locked_at'] !== null) {
                throw new AccessDeniedException('Ce trajet n’est plus un brouillon modifiable.');
            }
            $this->em->refresh($trip, LockMode::PESSIMISTIC_WRITE);
            $this->assertEditable($trip);
            $operation($trip);
        });
    }
}
