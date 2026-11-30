<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Time;
use App\Enum\BookingStatus;
use App\Enum\TripStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'review')]
#[ORM\UniqueConstraint(name: 'uniq_review_booking_author', columns: ['booking_id', 'author_id'])]
class Review
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Booking $booking;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $author;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $recipient;

    #[ORM\Column]
    private int $rating;

    #[ORM\Column(length: 1000, nullable: true)]
    private ?string $comment;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Booking $booking, User $author, User $recipient, int $rating, ?string $comment, DateTimeImmutable $at)
    {
        $at = Time::utc($at);
        $comment = $comment === null ? null : trim($comment);
        $trip = $booking->getTrip();
        $driver = $trip->getDriver();
        $passenger = $booking->getPassenger();
        $validPair = ($author === $driver && $recipient === $passenger)
            || ($author === $passenger && $recipient === $driver);
        if ($rating < 1 || $rating > 5 || ($comment !== null && mb_strlen($comment) > 1000)
            || $author === $recipient || !$validPair
            || $trip->getStatus() !== TripStatus::COMPLETED || $booking->getStatus() !== BookingStatus::COMPLETED
            || $booking->getCompletedAt() === null || $at < $booking->getCompletedAt()
        ) {
            throw new \InvalidArgumentException('Review needs two eligible participants, a valid rating and a completed journey.');
        }
        $this->booking = $booking;
        $this->author = $author;
        $this->recipient = $recipient;
        $this->rating = $rating;
        $this->comment = $comment === '' ? null : $comment;
        $this->createdAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getAuthor(): User
    {
        return $this->author;
    }

    public function getRecipient(): User
    {
        return $this->recipient;
    }

    public function getRating(): int
    {
        return $this->rating;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
