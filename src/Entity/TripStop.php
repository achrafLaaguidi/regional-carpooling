<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Time;
use App\Enum\TripStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'trip_stop')]
#[ORM\UniqueConstraint(name: 'uniq_stop_position', columns: ['trip_id', 'position'])]
#[ORM\UniqueConstraint(name: 'uniq_stop_city', columns: ['trip_id', 'city_id'])]
#[ORM\Index(name: 'idx_stop_city_departure', columns: ['city_id', 'scheduled_departure_at'])]
class TripStop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stops')]
    #[ORM\JoinColumn(nullable: false)]
    private Trip $trip;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private City $city;

    #[ORM\Column]
    private int $position;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $scheduledArrivalAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $scheduledDepartureAt = null;

    public function __construct(
        Trip $trip,
        City $city,
        int $position,
        ?DateTimeImmutable $arrival,
        ?DateTimeImmutable $departure,
    ) {
        $arrival = $arrival === null ? null : Time::utc($arrival);
        $departure = $departure === null ? null : Time::utc($departure);
        if ($position < 0 || $position > 2_147_483_647 || ($arrival === null && $departure === null)
            || ($arrival !== null && $departure !== null && $departure < $arrival)
        ) {
            throw new \InvalidArgumentException('Invalid stop position or schedule.');
        }
        $this->trip = $trip;
        $this->city = $city;
        $this->position = $position;
        $this->scheduledArrivalAt = $arrival;
        $this->scheduledDepartureAt = $departure;
    }

    public function rescheduleDraft(?DateTimeImmutable $arrival, ?DateTimeImmutable $departure): void
    {
        if ($this->trip->getStatus() !== TripStatus::DRAFT || $this->trip->getItineraryLockedAt() !== null) {
            throw new \DomainException('Only an unlocked draft stop can be rescheduled.');
        }
        $arrival = $arrival === null ? null : Time::utc($arrival);
        $departure = $departure === null ? null : Time::utc($departure);
        $stops = $this->trip->getStops();
        $position = $this->position;
        $previousDeparture = ($stops[$position - 1] ?? null)?->getScheduledDepartureAt();
        $next = $stops[$position + 1] ?? null;
        $nextArrival = $next?->getScheduledArrivalAt();
        if (($stops[$position] ?? null) !== $this
            || ($position === 0 && ($arrival !== null || $departure === null))
            || ($position > 0 && ($arrival === null || $previousDeparture === null || $arrival <= $previousDeparture))
            || ($departure !== null && $arrival !== null && $departure < $arrival)
            || ($next !== null && ($departure === null || $nextArrival === null || $departure >= $nextArrival))
        ) {
            throw new \InvalidArgumentException('Stop schedule conflicts with neighboring stops.');
        }

        $this->scheduledArrivalAt = $arrival;
        $this->scheduledDepartureAt = $departure;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getCity(): City
    {
        return $this->city;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getScheduledArrivalAt(): ?DateTimeImmutable
    {
        return $this->scheduledArrivalAt;
    }

    public function getScheduledDepartureAt(): ?DateTimeImmutable
    {
        return $this->scheduledDepartureAt;
    }

    public function __toString(): string
    {
        return 'Étape '.($this->position + 1).' (#'.$this->id.')';
    }
}
