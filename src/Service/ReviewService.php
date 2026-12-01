<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Time;
use App\Entity\{Review, Trip};
use App\Enum\{BookingStatus, BusinessError, TripStatus};
use App\Exception\BusinessRuleViolation;
use App\Repository\BookingRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class ReviewService
{
    public function __construct(
        private readonly TripTransaction $transactions,
        private readonly BookingRepository $bookings,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function isJourneyCompleted(TripStatus $trip, BookingStatus $booking): bool
    {
        return $trip === TripStatus::COMPLETED && $booking === BookingStatus::COMPLETED;
    }

    public function submitReview(int $actorId, int $bookingId, int $rating, ?string $comment = null): Review
    {
        if ($rating < 1 || $rating > 5 || ($comment !== null && !mb_check_encoding($comment, 'UTF-8'))) {
            throw new BusinessRuleViolation(BusinessError::REVIEW_NOT_ALLOWED);
        }
        $tripId = $this->bookings->tripIdFor($bookingId) ?? throw new BusinessRuleViolation(BusinessError::NOT_FOUND);

        try {
            return $this->transactions->run($tripId, function (Trip $trip) use ($actorId, $bookingId, $rating, $comment): Review {
                $booking = $this->bookings->find($bookingId);
                if ($booking === null || $booking->getTrip()->getId() !== $trip->getId()) {
                    throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
                }
                $driver = $trip->getDriver();
                $passenger = $booking->getPassenger();
                [$author, $recipient] = match ($actorId) {
                    $driver->getId() => [$driver, $passenger],
                    $passenger->getId() => [$passenger, $driver],
                    default => throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED),
                };
                if ($author->getId() === $recipient->getId()
                    || !self::isJourneyCompleted($trip->getStatus(), $booking->getStatus())
                ) {
                    throw new BusinessRuleViolation(BusinessError::REVIEW_NOT_ALLOWED);
                }
                if ($this->em->getRepository(Review::class)->count(['booking' => $booking, 'author' => $author]) > 0) {
                    throw new BusinessRuleViolation(BusinessError::DUPLICATE_REVIEW);
                }
                try {
                    $review = new Review($booking, $author, $recipient, $rating, $comment, Time::utc($this->clock->now()));
                } catch (\InvalidArgumentException $exception) {
                    throw new BusinessRuleViolation(BusinessError::REVIEW_NOT_ALLOWED, $exception);
                }
                $this->em->persist($review);

                return $review;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new BusinessRuleViolation(BusinessError::DUPLICATE_REVIEW, $exception);
        }
    }
}
