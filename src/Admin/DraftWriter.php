<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\Trip;
use App\Enum\{BusinessError, TripStatus};
use App\Exception\{BusinessRuleViolation, InconsistentTripData};
use App\Service\TripTransaction;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException, NotFoundHttpException};
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class DraftWriter
{
    public function __construct(private readonly TripTransaction $transactions)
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
        try {
            $this->transactions->run($trip->getId() ?? 0, function (Trip $fresh) use ($operation): void {
                $this->assertEditable($fresh);
                $operation($fresh);
            });
        } catch (BusinessRuleViolation $exception) {
            throw match ($exception->reason) {
                BusinessError::NOT_FOUND => new NotFoundHttpException('Ce trajet n’existe plus.', $exception),
                BusinessError::TEMPORARY_CONFLICT => new ConflictHttpException('Le trajet est occupé. Rechargez le formulaire avant de réessayer.', $exception),
                default => $exception,
            };
        } catch (InconsistentTripData $exception) {
            if ($exception->getPrevious() instanceof \Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) {
                throw $exception->getPrevious(); // Existing form layer reports forbidden reference changes.
            }
            throw $exception;
        }
    }
}
