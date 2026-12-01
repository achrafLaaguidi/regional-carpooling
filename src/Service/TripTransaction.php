<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\{Booking, Trip};
use App\Enum\BusinessError;
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use Doctrine\DBAL\Connection;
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
        return $this->within(function (Connection $db) use ($tripId, $operation): mixed {
            $result = $operation($this->lockTrip($db, $tripId));
            $this->em->flush();

            return $result;
        });
    }

    /** @param callable(Trip): Booking $operation */
    public function runForBookingRequest(int $passenger, string $key, string $fingerprint, int $tripId, callable $operation): Booking
    {
        return $this->within(function (Connection $db) use ($passenger, $key, $fingerprint, $tripId, $operation): Booking {
            if ($db->fetchOne('SELECT id FROM app_user WHERE id = ?', [$passenger]) === false) {
                throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            }

            // Claim the passenger key before locking any Trip (including requests for different trips).
            // The no-op duplicate update acquires the existing row lock without replacing its fingerprint.
            $db->executeStatement(
                'INSERT INTO booking_request (passenger_id, operation_id, fingerprint) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE operation_id = operation_id',
                [$passenger, $key, $fingerprint],
            );
            $request = $db->fetchAssociative(
                'SELECT fingerprint, booking_id FROM booking_request WHERE passenger_id = ? AND operation_id = ? FOR UPDATE',
                [$passenger, $key],
            );
            if ($request === false) {
                throw new InconsistentTripData('The locked booking request could not be read.');
            }
            if (!hash_equals($request['fingerprint'], $fingerprint)) {
                throw new BusinessRuleViolation(BusinessError::IDEMPOTENCY_CONFLICT);
            }
            if ($request['booking_id'] !== null) {
                $this->em->clear();
                $booking = $this->em->find(Booking::class, (int) $request['booking_id']);
                if ($booking === null || $booking->getPassenger()->getId() !== $passenger || $booking->getTrip()->getId() !== $tripId) {
                    throw new InconsistentTripData('The stored booking request has inconsistent references.');
                }

                return $booking;
            }

            $booking = $operation($this->lockTrip($db, $tripId));
            $this->em->flush();
            if ($db->update('booking_request', ['booking_id' => $booking->getId()], ['passenger_id' => $passenger, 'operation_id' => $key]) !== 1) {
                throw new InconsistentTripData('The booking request could not be finalized.');
            }

            return $booking;
        });
    }

    private function lockTrip(Connection $db, int $tripId): Trip
    {
        if ($tripId < 1 || $db->fetchOne('SELECT id FROM trip WHERE id = ? FOR UPDATE', [$tripId]) === false) {
            throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
        }
        // Refreshing only Trip would leave the other previously hydrated rows stale.
        $this->em->clear();

        return $this->em->find(Trip::class, $tripId) ?? throw new InconsistentTripData('The locked trip could not be read.');
    }

    private function within(callable $operation): mixed
    {
        $db = $this->em->getConnection();
        if ($db->isTransactionActive() || !$this->em->isOpen()) {
            throw new \LogicException('A trip operation needs its own transaction and an open EntityManager.');
        }
        $unitOfWork = $this->em->getUnitOfWork();
        if ($unitOfWork->getScheduledEntityInsertions() !== [] || $unitOfWork->getScheduledEntityDeletions() !== []) {
            throw new \LogicException('Do not stage unrelated ORM writes before a trip operation.');
        }
        try {
            // Without SESSION this changes only the next MySQL transaction.
            $db->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $db->beginTransaction();
            $result = $operation($db);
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
