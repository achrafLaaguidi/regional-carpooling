<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Trip;
use App\Enum\BusinessError;
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use Doctrine\DBAL\Exception\{ForeignKeyConstraintViolationException, RetryableException};
use Doctrine\ORM\EntityManagerInterface;

final class TripTransaction
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * The caller must not stage other ORM writes. An operation takes IDs, not
     * managed aggregates: its unit of work is replaced after acquiring the lock.
     *
     * @template T
     * @param callable(Trip): T $operation
     * @return T
     */
    public function run(int $tripId, callable $operation): mixed
    {
        $db = $this->em->getConnection();
        if ($db->isTransactionActive() || !$this->em->isOpen()) {
            throw new \LogicException('A trip operation needs its own transaction and an open EntityManager.');
        }
        $unitOfWork = $this->em->getUnitOfWork();
        if ($unitOfWork->getScheduledEntityInsertions() !== [] || $unitOfWork->getScheduledEntityDeletions() !== []) {
            throw new \LogicException('Do not stage unrelated ORM writes before a trip operation.');
        }
        if ($tripId < 1) {
            throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
        }
        try {
            // Without SESSION this changes only the next MySQL transaction.
            $db->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $db->beginTransaction();
            if ($db->fetchOne('SELECT id FROM trip WHERE id = ? FOR UPDATE', [$tripId]) === false) {
                throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
            }

            // Refreshing only Trip would not refresh already hydrated stops, segments or bookings.
            $this->em->clear();
            $trip = $this->em->find(Trip::class, $tripId) ?? throw new InconsistentTripData('The locked trip could not be read.');
            $result = $operation($trip);
            $this->em->flush();
            $db->commit();

            return $result;
        } catch (\Throwable $exception) {
            if ($db->isTransactionActive()) {
                try {
                    $db->rollBack();
                } catch (\Throwable) {
                    // MySQL can already have rolled back a deadlock victim. Never reuse this connection state.
                    $db->close();
                }
            }
            if ($this->em->isOpen()) {
                $this->em->clear();
            }
            if ($exception instanceof RetryableException) {
                throw new BusinessRuleViolation(BusinessError::TEMPORARY_CONFLICT, $exception);
            }
            if ($exception instanceof ForeignKeyConstraintViolationException) {
                throw new InconsistentTripData('A required association changed during the transaction.', 0, $exception);
            }

            throw $exception;
        }
    }
}
