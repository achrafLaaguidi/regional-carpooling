<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Money;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripSegment;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\TripStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DomainModelTest extends TestCase
{
    public function testSnapshotUsesAllSegmentsAndIntegerCentimes(): void
    {
        [$trip, $passenger, $date] = $this->publishedTrip();
        [$first, $intermediate, $last] = $trip->getStops();
        $partial = new Booking($trip, $passenger, $first, $intermediate, 1, 'TEST-PARTIAL', $date);
        $complete = new Booking($trip, $passenger, $first, $last, 2, 'TEST-COMPLETE', $date);
        self::assertSame(5001, $partial->getTotalPriceCents());
        self::assertSame(12_502, $complete->getUnitPriceCents());
        self::assertSame(25_004, $complete->getTotalPriceCents());
        self::assertSame(BookingStatus::PENDING, $complete->getStatus());
        self::assertSame('UTC', $first->getScheduledDepartureAt()->getTimezone()->getName());
        self::assertSame('10:00:00.000000', $first->getScheduledDepartureAt()->format('H:i:s.u'));
        self::assertSame([0, 1, 2], array_map(static fn ($stop): int => $stop->getPosition(), $trip->getStops()));
    }

    public function testPassengerCancellationKeepsItineraryLockedAndPriceUnchanged(): void
    {
        [$trip, $passenger, $date] = $this->publishedTrip();
        [$first, $intermediate] = $trip->getStops();
        $booking = new Booking($trip, $passenger, $first, $intermediate, 1, 'TEST-CANCEL', $date);
        $payment = new Payment($booking, 'SIM-CANCEL', $date);
        $booking->confirm($date);
        $payment->markPaid($date);
        $at = $date->modify('+1 hour');
        $booking->cancel('Exemple fictif', $at);
        $payment->refundTo(intdiv($booking->getTotalPriceCents(), 2), $at);
        self::assertSame(BookingStatus::CANCELLED, $booking->getStatus());
        self::assertSame($date->getTimestamp(), $trip->getItineraryLockedAt()->getTimestamp());
        self::assertSame(5001, $payment->getAmountCents());
        self::assertSame(2500, $payment->getRefundedAmountCents());
        self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $payment->getStatus());

        $this->expectException(\DomainException::class);
        $trip->addStop(new City('Rabat', 'rabat'), $at, null);
    }

    public function testRejectsNonPositiveSeatCount(): void
    {
        [$trip, $passenger, $date] = $this->publishedTrip();
        [$first, $end] = $trip->getStops();
        $this->expectException(\InvalidArgumentException::class);
        new Booking($trip, $passenger, $first, $end, 0, 'TEST-SEATS', $date);
    }

    public function testRejectsDriverBooking(): void
    {
        [$trip, , $date] = $this->publishedTrip();
        [$first, $end] = $trip->getStops();
        $this->expectException(\InvalidArgumentException::class);
        new Booking($trip, $trip->getDriver(), $first, $end, 1, 'TEST-DRIVER', $date);
    }

    public function testRejectsEndpointsFromAnotherTrip(): void
    {
        [$trip, $passenger, $date] = $this->publishedTrip();
        [$other] = $this->publishedTrip();
        $this->expectException(\InvalidArgumentException::class);
        new Booking($trip, $passenger, $trip->getStops()[0], $other->getStops()[2], 1, 'TEST-OTHER', $date);
    }

    public function testSegmentMustConnectAdjacentStops(): void
    {
        [$trip] = $this->publishedTrip();
        [$first, , $end] = $trip->getStops();
        $this->expectException(\InvalidArgumentException::class);
        new TripSegment($trip, $first, $end, 200);
    }

    public function testRejectsSeatCapacityAboveVehicleSnapshot(): void
    {
        [$trip, , $date] = $this->publishedTrip();
        $this->expectException(\InvalidArgumentException::class);
        new Trip($trip->getDriver(), $trip->getVehicle(), 4, $date);
    }

    public function testDraftWithMissingSegmentCannotPublish(): void
    {
        [$published, , $date] = $this->publishedTrip();
        $draft = new Trip($published->getDriver(), $published->getVehicle(), 1, $date);
        $draft->addStop(new City('Agadir', 'agadir'), null, $date->modify('+1 day'));
        $draft->addStop(new City('Safi', 'safi'), $date->modify('+1 day +2 hours'), null);
        self::assertSame(TripStatus::DRAFT, $draft->getStatus());
        $this->expectException(\DomainException::class);
        $draft->publish($date);
    }

    public function testRejectsRealisticallyUnboundedPaymentTotal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::total(Money::MAX_CENTS, PHP_INT_MAX);
    }

    public function testReviewsRequireACompletedBookingWithAValidRating(): void
    {
        [$trip, $passenger, $date] = $this->publishedTrip();
        [$first, , $end] = $trip->getStops();
        $booking = new Booking($trip, $passenger, $first, $end, 1, 'TEST-RATING', $date);
        $booking->confirm($date);
        $trip->start($first->getScheduledDepartureAt());
        $trip->complete($end->getScheduledArrivalAt());
        $booking->complete($end->getScheduledArrivalAt());
        $reviewAt = $end->getScheduledArrivalAt()->modify('+1 hour');
        self::assertSame(5, (new Review($booking, $passenger, $trip->getDriver(), 5, null, $reviewAt))->getRating());
        $this->expectException(\InvalidArgumentException::class);
        new Review($booking, $passenger, $trip->getDriver(), 6, null, $reviewAt);
    }

    public function testCancelledBookingCannotAuthorizeAReview(): void
    {
        [$trip, $passenger, $date] = $this->publishedTrip();
        [$first, , $end] = $trip->getStops();
        $booking = new Booking($trip, $passenger, $first, $end, 1, 'TEST-NOREVIEW', $date);
        $booking->confirm($date);
        $booking->cancel('Exemple fictif', $date);
        $trip->start($first->getScheduledDepartureAt());
        $trip->complete($end->getScheduledArrivalAt());
        $this->expectException(\InvalidArgumentException::class);
        new Review($booking, $passenger, $trip->getDriver(), 5, null, $end->getScheduledArrivalAt());
    }

    public function testAccountNormalizesEmailAndRefusesPlaintextPassword(): void
    {
        $at = new DateTimeImmutable('2026-11-30T00:00:00Z');
        $account = new User('Alex', 'Atlas', ' ALex@EXAMPLE.TEST ', $at);
        self::assertSame('alex@example.test', $account->getUserIdentifier());
        $this->expectException(\InvalidArgumentException::class);
        $account->setPasswordHash('not-a-hash', $at);
    }

    /** @return array{Trip, User, DateTimeImmutable} */
    private function publishedTrip(): array
    {
        $date = new DateTimeImmutable('2026-12-01T09:00:00+01:00');
        $departure = new DateTimeImmutable('2026-12-03T11:00:00.500000+01:00');
        $driver = new User('Sam', 'Atlas', 'driver@example.test', $date);
        $passenger = new User('Alex', 'Souss', 'passenger@example.test', $date);
        $vehicle = new Vehicle($driver, 'Dacia', 'Logan', 'Gris', 'DEMO-1', 3, $date);
        $trip = new Trip($driver, $vehicle, 3, $date);
        $a = $trip->addStop(new City('Agadir', 'agadir'), null, $departure);
        $b = $trip->addStop(new City('Marrakech', 'marrakech'), $departure->modify('+3 hours'), $departure->modify('+195 minutes'));
        $c = $trip->addStop(new City('Casablanca', 'casablanca'), $departure->modify('+6 hours'), null);
        $trip->addSegment($a, $b, 5001, 252_000);
        $trip->addSegment($b, $c, 7501, 242_000);
        $trip->publish($date);

        return [$trip, $passenger, $date];
    }
}
