<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Money;
use App\Enum\TripStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'trip_segment')]
class TripSegment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'segments')]
    #[ORM\JoinColumn(nullable: false)]
    private Trip $trip;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private TripStop $fromStop;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private TripStop $toStop;

    #[ORM\Column]
    private int $priceCents;

    #[ORM\Column(nullable: true)]
    private ?int $distanceMeters;

    public function __construct(Trip $trip, TripStop $from, TripStop $to, int $priceCents, ?int $distanceMeters = null)
    {
        Money::ensureValid($priceCents);
        if ($from->getTrip() !== $trip || $to->getTrip() !== $trip || $to->getPosition() !== $from->getPosition() + 1
            || ($distanceMeters !== null && ($distanceMeters < 1 || $distanceMeters > 2_147_483_647))
        ) {
            throw new \InvalidArgumentException('Segment must connect adjacent stops of its trip and have a valid distance.');
        }
        $this->trip = $trip;
        $this->fromStop = $from;
        $this->toStop = $to;
        $this->priceCents = $priceCents;
        $this->distanceMeters = $distanceMeters;
    }

    public function reviseDraftPricing(int $priceCents, ?int $distanceMeters): void
    {
        if ($this->trip->getStatus() !== TripStatus::DRAFT || $this->trip->getItineraryLockedAt() !== null) {
            throw new \DomainException('Only an unlocked draft segment can be revised.');
        }
        Money::ensureValid($priceCents);
        if ($distanceMeters !== null && ($distanceMeters < 1 || $distanceMeters > 2_147_483_647)) {
            throw new \InvalidArgumentException('Invalid distance in meters.');
        }

        $this->priceCents = $priceCents;
        $this->distanceMeters = $distanceMeters;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getFromStop(): TripStop
    {
        return $this->fromStop;
    }

    public function getToStop(): TripStop
    {
        return $this->toStop;
    }

    public function getPriceCents(): int
    {
        return $this->priceCents;
    }

    public function getDistanceMeters(): ?int
    {
        return $this->distanceMeters;
    }
}
