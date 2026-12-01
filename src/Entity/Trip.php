<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Money;
use App\Domain\Time;
use App\Enum\TripStatus;
use App\Repository\TripRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\Table(name: 'trip')]
#[ORM\Index(name: 'idx_trip_driver_status', columns: ['driver_id', 'status'])]
#[ORM\Index(name: 'idx_trip_status', columns: ['status'])]
class Trip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $driver;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Vehicle $vehicle;

    #[ORM\Column]
    private int $seatCapacity;

    #[ORM\Column(length: 16, enumType: TripStatus::class)]
    private TripStatus $status = TripStatus::DRAFT;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $publishedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $completedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $itineraryLockedAt = null;

    /** @var Collection<int, TripStop> */
    #[ORM\OneToMany(targetEntity: TripStop::class, mappedBy: 'trip')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $stops;

    /** @var Collection<int, TripSegment> */
    #[ORM\OneToMany(targetEntity: TripSegment::class, mappedBy: 'trip')]
    private Collection $segments;

    public function __construct(User $driver, Vehicle $vehicle, int $seatCapacity, DateTimeImmutable $createdAt)
    {
        if ($vehicle->getOwner() !== $driver || $seatCapacity < 1 || $seatCapacity > $vehicle->getPassengerCapacity()) {
            throw new \InvalidArgumentException('Trip must use the driver vehicle and offer a valid capacity.');
        }

        $this->driver = $driver;
        $this->vehicle = $vehicle;
        $this->seatCapacity = $seatCapacity;
        $this->createdAt = $this->updatedAt = Time::utc($createdAt);
        $this->stops = new ArrayCollection();
        $this->segments = new ArrayCollection();
    }

    public function reviseDraftCapacity(int $capacity, DateTimeImmutable $at): void
    {
        $this->requireDraft();
        $at = Time::utc($at);
        if ($capacity < 1 || $capacity > $this->vehicle->getPassengerCapacity() || $at < $this->updatedAt) {
            throw new \InvalidArgumentException('Invalid capacity or update time.');
        }
        $this->seatCapacity = $capacity;
        $this->updatedAt = $at;
    }

    public function appendScheduledStop(City $city, ?DateTimeImmutable $arrival, ?DateTimeImmutable $departure): TripStop
    {
        $this->requireDraft();
        $arrival = $arrival === null ? null : Time::utc($arrival);
        $departure = $departure === null ? null : Time::utc($departure);
        $last = $this->stops->last();
        $previousDeparture = $last === false ? null : $last->getScheduledDepartureAt();
        if (($last === false && ($arrival !== null || $departure === null))
            || ($last !== false && ($previousDeparture === null || $arrival === null || $arrival <= $previousDeparture))
        ) {
            throw new \InvalidArgumentException('Schedule does not extend the draft itinerary.');
        }

        return $this->addStop($city, $arrival, $departure);
    }

    public function addStop(City $city, ?DateTimeImmutable $arrival, ?DateTimeImmutable $departure): TripStop
    {
        $this->requireDraft();
        foreach ($this->stops as $stop) {
            if ($stop->getCity()->getSlug() === $city->getSlug()) {
                throw new \InvalidArgumentException('A journey cannot visit the same city twice.');
            }
        }

        $stop = new TripStop($this, $city, $this->stops->count(), $arrival, $departure);
        $this->stops->add($stop);

        return $stop;
    }

    public function addSegment(TripStop $from, TripStop $to, int $priceCents, ?int $distanceMeters = null): TripSegment
    {
        $this->requireDraft();
        if (!$this->stops->contains($from) || !$this->stops->contains($to)) {
            throw new \InvalidArgumentException('Segment endpoints must be in the itinerary.');
        }
        foreach ($this->segments as $segment) {
            if ($segment->getFromStop() === $from || $segment->getToStop() === $to) {
                throw new \InvalidArgumentException('Duplicate itinerary segment.');
            }
        }

        $segment = new TripSegment($this, $from, $to, $priceCents, $distanceMeters);
        $this->segments->add($segment);

        return $segment;
    }

    /** The caller removes old rows before recreating the unlocked draft under TripTransaction. */
    public function clearDraftItinerary(): void
    {
        $this->requireDraft();
        $this->segments->clear();
        $this->stops->clear();
    }

    /** @return list<TripStop> */
    public function getStops(): array
    {
        return array_values($this->stops->toArray());
    }

    /** @return list<TripSegment> */
    public function getSegments(): array
    {
        return array_values($this->segments->toArray());
    }

    public function publish(DateTimeImmutable $at): void
    {
        $this->requireDraft();
        $at = Time::utc($at);
        $stops = $this->getStops();
        $last = count($stops) - 1;
        if ($this->vehicle->getOwner() !== $this->driver || $this->seatCapacity < 1
            || $this->seatCapacity > $this->vehicle->getPassengerCapacity()
            || $last < 1 || $this->segments->count() !== $last
            || $at < $this->updatedAt || $stops[0]->getScheduledDepartureAt() === null
            || $at >= $stops[0]->getScheduledDepartureAt()
        ) {
            throw new \DomainException('Publication needs a complete itinerary and a future departure.');
        }

        foreach ($stops as $position => $stop) {
            $arrival = $stop->getScheduledArrivalAt();
            $departure = $stop->getScheduledDepartureAt();
            if ($stop->getPosition() !== $position || ($arrival === null) !== ($position === 0)
                || ($departure === null) !== ($position === $last)
                || ($arrival !== null && $departure !== null && $arrival > $departure)
                || ($position > 0 && $arrival <= $stops[$position - 1]->getScheduledDepartureAt())
            ) {
                throw new \DomainException('Itinerary stops must have a coherent chronological schedule.');
            }
        }

        $this->quotePortion($stops[0], $stops[$last]);
        $this->publishedAt = $this->updatedAt = $at;
        $this->status = TripStatus::PUBLISHED;
    }

    /** @return list<TripSegment> */
    public function portionSegments(TripStop $boarding, TripStop $alighting): array
    {
        $stops = $this->getStops();
        $start = $boarding->getPosition();
        $end = $alighting->getPosition();
        if ($start >= $end || ($stops[$start] ?? null) !== $boarding || ($stops[$end] ?? null) !== $alighting) {
            throw new \InvalidArgumentException('Invalid booking endpoints.');
        }

        $segments = [];
        foreach ($this->segments as $segment) {
            $position = $segment->getFromStop()->getPosition();
            if ($position < $start || $position >= $end) {
                continue;
            }
            if (isset($segments[$position]) || $segment->getTrip() !== $this
                || ($stops[$position] ?? null) !== $segment->getFromStop()
                || ($stops[$position + 1] ?? null) !== $segment->getToStop()
                || $segment->getToStop()->getPosition() !== $position + 1
            ) {
                throw new \DomainException('The requested portion contains an inconsistent segment.');
            }
            $segments[$position] = $segment;
        }
        if (count($segments) !== $end - $start) {
            throw new \DomainException('The requested portion is incomplete.');
        }
        ksort($segments);

        return array_values($segments);
    }

    public function quotePortion(TripStop $boarding, TripStop $alighting): int
    {
        $cents = 0;
        foreach ($this->portionSegments($boarding, $alighting) as $segment) {
            $price = $segment->getPriceCents();
            Money::ensureValid($price);
            if ($price > Money::MAX_CENTS - $cents) {
                throw new \DomainException('Portion price exceeds the supported limit.');
            }
            $cents += $price;
        }

        return $cents;
    }

    /** Called by booking confirmation; never clear the first confirmation timestamp. */
    public function lockItinerary(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        if ($this->status !== TripStatus::PUBLISHED || $this->publishedAt === null || $at < $this->publishedAt) {
            throw new \DomainException('Only a published itinerary can be locked by confirmation.');
        }
        if ($this->itineraryLockedAt === null) {
            $this->itineraryLockedAt = $at;
            if ($at > $this->updatedAt) {
                $this->updatedAt = $at;
            }
        }
    }

    public function start(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        $first = $this->stops->first();
        $departure = $first === false ? null : $first->getScheduledDepartureAt();
        if ($this->status !== TripStatus::PUBLISHED || $departure === null
            || $at < $departure || $at < $this->updatedAt
        ) {
            throw new \DomainException('Trip cannot start yet.');
        }
        $this->updatedAt = $at;
        $this->status = TripStatus::IN_PROGRESS;
    }

    public function complete(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        $last = $this->stops->last();
        $arrival = $last === false ? null : $last->getScheduledArrivalAt();
        if ($this->status !== TripStatus::IN_PROGRESS || $arrival === null
            || $at < $arrival || $at < $this->updatedAt
        ) {
            throw new \DomainException('Trip cannot complete yet.');
        }
        $this->completedAt = $this->updatedAt = $at;
        $this->status = TripStatus::COMPLETED;
    }

    public function cancel(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        $first = $this->stops->first();
        $departure = $first === false ? null : $first->getScheduledDepartureAt();
        if (!in_array($this->status, [TripStatus::DRAFT, TripStatus::PUBLISHED], true)
            || $at < $this->updatedAt
            || ($this->status === TripStatus::PUBLISHED && ($departure === null || $at >= $departure))
        ) {
            throw new \DomainException('Trip cannot be cancelled at this time.');
        }
        $this->cancelledAt = $this->updatedAt = $at;
        $this->status = TripStatus::CANCELLED;
    }

    private function requireDraft(): void
    {
        if ($this->status !== TripStatus::DRAFT || $this->itineraryLockedAt !== null) {
            throw new \DomainException('Editing this itinerary is not supported.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): User
    {
        return $this->driver;
    }

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function getSeatCapacity(): int
    {
        return $this->seatCapacity;
    }

    public function getStatus(): TripStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getPublishedAt(): ?DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getCancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getItineraryLockedAt(): ?DateTimeImmutable
    {
        return $this->itineraryLockedAt;
    }

    public function __toString(): string
    {
        return 'Trajet #'.$this->id;
    }
}
