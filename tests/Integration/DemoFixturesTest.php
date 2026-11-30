<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripSegment;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Enum\PaymentStatus;
use App\Enum\TripStatus;
use DateTimeImmutable;

final class DemoFixturesTest extends MySqlTestCase
{
    public function testFixturesCoverTheDomainWithoutOverbooking(): void
    {
        $this->loadDemo();
        foreach ([
            User::class => 8, City::class => 8, Vehicle::class => 4, Trip::class => 8,
            TripStop::class => 20, TripSegment::class => 12, Booking::class => 11, Payment::class => 11, Review::class => 2,
        ] as $class => $count) {
            self::assertSame($count, $this->em->getRepository($class)->count([]), $class);
        }

        $scenarios = [];
        foreach ($this->em->getRepository(Trip::class)->findAll() as $trip) {
            $stops = $trip->getStops();
            $segments = $trip->getSegments();
            self::assertSame(range(0, count($stops) - 1), array_map(static fn (TripStop $stop): int => $stop->getPosition(), $stops));
            self::assertCount(count($stops) - 1, $segments);
            self::assertSame($trip->getDriver(), $trip->getVehicle()->getOwner());
            foreach ($segments as $segment) {
                $pos = $segment->getFromStop()->getPosition();
                self::assertSame($trip, $segment->getTrip());
                self::assertSame($stops[$pos], $segment->getFromStop());
                self::assertSame($stops[$pos + 1], $segment->getToStop());
            }

            $occupied = array_fill(0, count($segments), 0);
            $bookings = $this->em->getRepository(Booking::class)->findBy(['trip' => $trip]);
            foreach ($bookings as $booking) {
                $boarding = $booking->getBoardingStop();
                $alighting = $booking->getAlightingStop();
                self::assertSame($trip, $boarding->getTrip());
                self::assertSame($trip, $alighting->getTrip());
                $from = $boarding->getPosition();
                $to = $alighting->getPosition();
                self::assertLessThan($to, $from);
                self::assertNotSame($booking->getPassenger(), $trip->getDriver());
                $unit = 0;
                foreach ($segments as $segment) {
                    $pos = $segment->getFromStop()->getPosition();
                    if ($pos >= $from && $pos < $to) {
                        $unit += $segment->getPriceCents();
                    }
                }
                self::assertSame($unit * $booking->getSeatCount(), $booking->getTotalPriceCents());
                $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
                self::assertInstanceOf(Payment::class, $payment);
                self::assertSame($booking->getTotalPriceCents(), $payment->getAmountCents());
                self::assertGreaterThanOrEqual(0, $payment->getRefundedAmountCents());
                self::assertLessThanOrEqual($payment->getAmountCents(), $payment->getRefundedAmountCents());

                if ($booking->getStatus() === BookingStatus::COMPLETED) {
                    self::assertSame(TripStatus::COMPLETED, $trip->getStatus());
                }
                if (in_array($booking->getStatus(), [BookingStatus::CONFIRMED, BookingStatus::COMPLETED], true)) {
                    for ($pos = $from; $pos < $to; ++$pos) {
                        $occupied[$pos] += $booking->getSeatCount();
                    }
                }
                if ($booking->getReference() === 'DEMO-001') {
                    self::assertSame(BookingStatus::CANCELLED, $booking->getStatus());
                    self::assertSame(PaymentStatus::REFUNDED, $payment->getStatus());
                    self::assertSame($payment->getAmountCents(), $payment->getRefundedAmountCents());
                }
                if ($booking->getReference() === 'DEMO-010') {
                    self::assertSame(PaymentStatus::PARTIALLY_REFUNDED, $payment->getStatus());
                    self::assertSame(1750, $payment->getRefundedAmountCents());
                }
            }

            $available = array_map(static fn (int $seats): int => $trip->getSeatCapacity() - $seats, $occupied);
            self::assertGreaterThanOrEqual(0, min($available));
            $route = implode('-', array_map(static fn (TripStop $stop): string => $stop->getCity()->getSlug(), $stops));
            $scenarios[$route] = $available;
            if ($route === 'marrakech-casablanca-rabat') {
                self::assertGreaterThan(new DateTimeImmutable('2026-12-01T12:00:00Z'), $stops[0]->getScheduledDepartureAt());
                self::assertSame(TripStatus::PUBLISHED, $trip->getStatus());
            }
        }

        self::assertSame([0, 1], $scenarios['agadir-marrakech-casablanca']);
        self::assertSame([1, 1], $scenarios['agadir-essaouira-safi']);
        self::assertSame([3, 3], $scenarios['marrakech-casablanca-rabat']);

        foreach ($this->em->getRepository(Review::class)->findAll() as $review) {
            $booking = $review->getBooking();
            self::assertSame('DEMO-008', $booking->getReference());
            self::assertSame(BookingStatus::COMPLETED, $booking->getStatus());
            self::assertSame(TripStatus::COMPLETED, $booking->getTrip()->getStatus());
            self::assertNotSame($review->getAuthor(), $review->getRecipient());
            self::assertContains($review->getAuthor(), [$booking->getPassenger(), $booking->getTrip()->getDriver()]);
            self::assertContains($review->getRecipient(), [$booking->getPassenger(), $booking->getTrip()->getDriver()]);
            self::assertGreaterThanOrEqual($booking->getCompletedAt(), $review->getCreatedAt());
        }
    }
}
