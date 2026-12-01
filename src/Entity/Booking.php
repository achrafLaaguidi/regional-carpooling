<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Money;
use App\Domain\Time;
use App\Enum\BookingStatus;
use App\Enum\TripStatus;
use App\Repository\BookingRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Table(name: 'booking')]
#[ORM\UniqueConstraint(name: 'uniq_booking_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_booking_trip_status', columns: ['trip_id', 'status'])]
#[ORM\Index(name: 'idx_booking_passenger_status', columns: ['passenger_id', 'status'])]
class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Trip $trip;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $passenger;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private TripStop $boardingStop;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private TripStop $alightingStop;

    #[ORM\Column(length: 32)]
    private string $reference;

    #[ORM\Column]
    private int $seatCount;

    #[ORM\Column]
    private int $unitPriceCents;

    #[ORM\Column]
    private int $totalPriceCents;

    #[ORM\Column(length: 16, enumType: BookingStatus::class)]
    private BookingStatus $status = BookingStatus::PENDING;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $completedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cancellationReason = null;

    public function __construct(
        Trip $trip,
        User $passenger,
        TripStop $boardingStop,
        TripStop $alightingStop,
        int $seatCount,
        string $reference,
        DateTimeImmutable $createdAt,
    ) {
        $createdAt = Time::utc($createdAt);
        $boardingTime = $boardingStop->getScheduledDepartureAt();
        if ($trip->getStatus() !== TripStatus::PUBLISHED || $trip->getPublishedAt() === null
            || $createdAt < $trip->getPublishedAt()
            || $boardingTime === null || $createdAt >= $boardingTime
            || $passenger === $trip->getDriver() || $seatCount > $trip->getSeatCapacity()
            || !preg_match('/^[A-Z0-9-]{4,32}\z/', $reference)
        ) {
            throw new \InvalidArgumentException('Invalid booking for the published trip.');
        }

        $this->unitPriceCents = $trip->quotePortion($boardingStop, $alightingStop);
        $this->totalPriceCents = Money::total($this->unitPriceCents, $seatCount);
        $this->trip = $trip;
        $this->passenger = $passenger;
        $this->boardingStop = $boardingStop;
        $this->alightingStop = $alightingStop;
        $this->seatCount = $seatCount;
        $this->reference = $reference;
        $this->createdAt = $createdAt;
    }

    /** Local state transition only. The caller must lock the trip and check capacity first. */
    public function confirm(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        $boarding = $this->boardingStop->getScheduledDepartureAt();
        if ($this->status !== BookingStatus::PENDING || $at < $this->createdAt
            || $boarding === null || $at >= $boarding
        ) {
            throw new \DomainException('Booking cannot be confirmed at this time.');
        }
        $this->trip->lockItinerary($at);
        $this->confirmedAt = $at;
        $this->status = BookingStatus::CONFIRMED;
    }

    public function complete(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        $completed = $this->trip->getCompletedAt();
        if ($this->status !== BookingStatus::CONFIRMED || $this->trip->getStatus() !== TripStatus::COMPLETED
            || $completed === null || $this->confirmedAt === null || $at < $completed || $at < $this->confirmedAt
        ) {
            throw new \DomainException('Only a confirmed booking of a completed trip can complete.');
        }
        $this->completedAt = $at;
        $this->status = BookingStatus::COMPLETED;
    }

    /** Record cancellation. This does not calculate or issue a refund. */
    public function cancel(string $reason, DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        $reason = trim($reason);
        $boarding = $this->boardingStop->getScheduledDepartureAt();
        if (!in_array($this->status, [BookingStatus::PENDING, BookingStatus::CONFIRMED], true)
            || $at < ($this->confirmedAt ?? $this->createdAt)
            || $boarding === null || $at >= $boarding
            || $reason === '' || mb_strlen($reason) > 255
        ) {
            throw new \DomainException('Booking cannot be cancelled with these details.');
        }
        $this->cancelledAt = $at;
        $this->cancellationReason = $reason;
        $this->status = BookingStatus::CANCELLED;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): Trip
    {
        return $this->trip;
    }

    public function getPassenger(): User
    {
        return $this->passenger;
    }

    public function getBoardingStop(): TripStop
    {
        return $this->boardingStop;
    }

    public function getAlightingStop(): TripStop
    {
        return $this->alightingStop;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getSeatCount(): int
    {
        return $this->seatCount;
    }

    public function getUnitPriceCents(): int
    {
        return $this->unitPriceCents;
    }

    public function getTotalPriceCents(): int
    {
        return $this->totalPriceCents;
    }

    public function getStatus(): BookingStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getConfirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getCancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function __toString(): string
    {
        return $this->reference;
    }
}
