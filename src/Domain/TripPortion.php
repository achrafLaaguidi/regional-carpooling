<?php

declare(strict_types=1);

namespace App\Domain;

use App\Entity\{Trip, TripStop};
use App\Enum\BusinessError;
use App\Exception\BusinessRuleViolation;

final readonly class TripPortion
{
    private function __construct(public TripStop $boarding, public TripStop $alighting)
    {
    }

    public static function resolve(Trip $trip, int $boardingId, int $alightingId): self
    {
        $boarding = $alighting = null;
        foreach ($trip->getStops() as $stop) {
            if ($stop->getId() === $boardingId) {
                $boarding = $stop;
            }
            if ($stop->getId() === $alightingId) {
                $alighting = $stop;
            }
        }
        if ($boarding === null || $alighting === null) {
            throw new BusinessRuleViolation(BusinessError::INVALID_PORTION);
        }

        return self::between($trip, $boarding, $alighting);
    }

    public static function between(Trip $trip, TripStop $boarding, TripStop $alighting): self
    {
        try {
            $trip->portionSegments($boarding, $alighting);
        } catch (\InvalidArgumentException|\DomainException $exception) {
            throw new BusinessRuleViolation(BusinessError::INVALID_PORTION, $exception);
        }

        return new self($boarding, $alighting);
    }

    public function start(): int
    {
        return $this->boarding->getPosition();
    }

    public function end(): int
    {
        return $this->alighting->getPosition();
    }

    public function trip(): Trip
    {
        return $this->boarding->getTrip();
    }
}
