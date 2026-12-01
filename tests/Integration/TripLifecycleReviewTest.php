<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\TripPortion;
use App\Entity\Trip;
use App\Enum\BusinessError;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class TripLifecycleReviewTest extends CommittedBusinessTestCase
{
    public function testOnlyOwnerCanPublishAndCompleteWithValidItineraryAndTime(): void
    {
        $invalid = $this->fixture(publish: false, complete: false);
        $this->rejects(BusinessError::INVALID_TRIP_TRANSITION, fn () => $this->lifecycle()->publish($invalid['driver'], $invalid['trip']));
        self::assertSame('draft', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$invalid['trip']]));

        $f = $this->fixture(publish: false);
        [$a, $b, $c] = $f['stops'];
        [$one, $two, $admin] = $f['riders'];
        $service = $this->lifecycle();
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $service->publish($admin, $f['trip']));
        $this->rejects(BusinessError::INVALID_TRIP_TRANSITION, fn () => $service->complete($f['driver'], $f['trip']));
        $service->publish($f['driver'], $f['trip']);
        self::assertSame('published', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$f['trip']]));
        $this->rejects(BusinessError::INVALID_TRIP_TRANSITION, fn () => $service->start($f['driver'], $f['trip']));
        $keeper = $this->booking()->reserve($one, $f['trip'], $a, $c, 1);
        $cancelled = $this->booking()->reserve($two, $f['trip'], $a, $b, 1);
        $this->cancellations()->cancelPassengerBooking($two, $cancelled->getId(), 'Libération anticipée');
        $lock = $this->observer->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']]);

        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $service->start($admin, $f['trip']));
        $service->start($f['driver'], $f['trip']);
        self::assertSame('in_progress', $this->observer->fetchOne('SELECT status FROM trip WHERE id = ?', [$f['trip']]));
        $this->rejects(BusinessError::REVIEW_NOT_ALLOWED, fn () => $this->reviews()->submitReview($one, $keeper->getId(), 5));
        $this->rejects(BusinessError::INVALID_TRIP_TRANSITION, fn () => $service->complete($f['driver'], $f['trip']));
        $this->clock->modify('2026-12-04T14:00:00Z');
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $service->complete($admin, $f['trip']));
        $service->complete($f['driver'], $f['trip']);

        self::assertSame('completed', $this->observer->fetchOne('SELECT status FROM booking WHERE id = ?', [$keeper->getId()]));
        self::assertSame('cancelled', $this->observer->fetchOne('SELECT status FROM booking WHERE id = ?', [$cancelled->getId()]));
        self::assertSame(['status' => 'completed', 'itinerary_locked_at' => $lock], $this->observer->fetchAssociative(
            'SELECT status, itinerary_locked_at FROM trip WHERE id = ?', [$f['trip']],
        ));
        self::assertSame(0, $this->availability()->remaining(TripPortion::resolve($this->em->find(Trip::class, $f['trip']), $a, $c)));
        $this->rejects(BusinessError::INVALID_TRIP_TRANSITION, fn () => $service->publish($f['driver'], $f['trip']));
        $this->rejects(BusinessError::CANCELLATION_NOT_ALLOWED, fn () => $this->cancellations()->cancelDriverTrip($f['driver'], $f['trip'], 'Trajet achevé'));
    }

    public function testMutualReviewsDeriveRecipientAndProtectUniqueness(): void
    {
        $f = $this->fixture();
        [$a, $b, $c] = $f['stops'];
        [$one, $two, $admin] = $f['riders'];
        $keep = $this->booking()->reserve($one, $f['trip'], $a, $c, 1);
        $drop = $this->booking()->reserve($two, $f['trip'], $a, $b, 1);
        $reviews = $this->reviews();
        $this->rejects(BusinessError::REVIEW_NOT_ALLOWED, fn () => $reviews->submitReview($one, $keep->getId(), 4));
        $this->cancellations()->cancelPassengerBooking($two, $drop->getId(), 'Annulation test');
        $this->clock->modify('2026-12-04T08:00:00Z');
        $this->lifecycle()->start($f['driver'], $f['trip']);
        $this->clock->modify('2026-12-04T14:00:00Z');
        $this->lifecycle()->complete($f['driver'], $f['trip']);
        $this->rejects(BusinessError::REVIEW_NOT_ALLOWED, fn () => $reviews->submitReview($two, $drop->getId(), 4));
        $this->rejects(BusinessError::ACCESS_DENIED, fn () => $reviews->submitReview($admin, $keep->getId(), 4));
        $this->rejects(BusinessError::REVIEW_NOT_ALLOWED, fn () => $reviews->submitReview($one, $keep->getId(), 0));
        $this->rejects(BusinessError::REVIEW_NOT_ALLOWED, fn () => $reviews->submitReview($one, $keep->getId(), 6));
        $this->rejects(BusinessError::REVIEW_NOT_ALLOWED, fn () => $reviews->submitReview($one, $keep->getId(), 4, str_repeat('é', 1001)));

        $reviews->submitReview($one, $keep->getId(), 5, 'Ponctuel');
        $reviews->submitReview($f['driver'], $keep->getId(), 1);
        $this->rejects(BusinessError::DUPLICATE_REVIEW, fn () => $reviews->submitReview($one, $keep->getId(), 4, 'Autre avis'));
        self::assertSame([
            ['author_id' => $one, 'recipient_id' => $f['driver'], 'rating' => 5, 'comment' => 'Ponctuel'],
            ['author_id' => $f['driver'], 'recipient_id' => $one, 'rating' => 1, 'comment' => null],
        ], $this->observer->fetchAllAssociative('SELECT author_id, recipient_id, rating, comment FROM review WHERE booking_id = ? ORDER BY id', [$keep->getId()]));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->observer->executeStatement(
            'INSERT INTO review (booking_id, author_id, recipient_id, rating, created_at)
             SELECT booking_id, author_id, recipient_id, rating, created_at FROM review WHERE booking_id = ? AND author_id = ?',
            [$keep->getId(), $one],
        );
    }
}
