<?php

declare(strict_types=1);

namespace App\Service;

use App\Admin\DraftWriter;
use App\Domain\Time;
use App\Entity\{City, Trip, TripStop, User};
use App\Enum\BusinessError;
use App\Exception\BusinessRuleViolation;
use App\Repository\TripRepository;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class DraftTripEditor
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TripRepository $trips,
        private readonly DraftWriter $writer,
        private readonly DriverGarage $garage,
    ) {
    }

    public function owned(int $actor, int $id): Trip
    {
        return $this->trips->findOneBy(['id' => $id, 'driver' => $actor]) ?? throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
    }

    public function create(int $actor, int $vehicleId, int $capacity, array $stops): Trip
    {
        $driver = $this->em->find(User::class, $actor) ?? throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
        $trip = new Trip($driver, $this->garage->owned($actor, $vehicleId), $capacity, $this->clock->now());
        $this->em->wrapInTransaction(function () use ($trip, $stops): void {
            $this->em->persist($trip);
            $this->appendItinerary($trip, $stops);
        });

        return $trip;
    }

    public function replace(int $actor, int $id, int $capacity, array $stops): void
    {
        // Only travel drafts without history are editable. Recheck both state and owner after acquiring the lock.
        $this->writer->write($this->owned($actor, $id), function (Trip $trip) use ($actor, $capacity, $stops): void {
            if ($trip->getDriver()->getId() !== $actor) {
                throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            }
            $trip->reviseDraftCapacity($capacity, $this->clock->now());
            $segments = $trip->getSegments();
            $oldStops = $trip->getStops();
            $trip->clearDraftItinerary();
            foreach ([...$segments, ...$oldStops] as $obsolete) {
                $this->em->remove($obsolete);
            }
            $this->em->flush(); // Release the old unique positions in the same Trip transaction.
            $this->appendItinerary($trip, $stops);
        });
    }

    public function formData(Trip $trip): array
    {
        $zone = new DateTimeZone('Africa/Casablanca');
        $prices = [];
        foreach ($trip->getSegments() as $segment) {
            $prices[$segment->getToStop()->getPosition()] = $segment->getPriceCents();
        }

        return ['capacity' => $trip->getSeatCapacity(), 'stops' => array_map(
            static fn (TripStop $stop): array => [
                'city' => $stop->getCity(), 'price' => $prices[$stop->getPosition()] ?? null,
                'arrival' => $stop->getScheduledArrivalAt()?->setTimezone($zone)->format('Y-m-d\TH:iP'),
                'departure' => $stop->getScheduledDepartureAt()?->setTimezone($zone)->format('Y-m-d\TH:iP'),
            ],
            $trip->getStops(),
        )];
    }

    private function appendItinerary(Trip $trip, array $rows): void
    {
        $rows = array_values($rows);
        if (count($rows) < 2 || count($rows) > 12) {
            throw new \InvalidArgumentException('Expected between 2 and 12 stops.');
        }
        $previous = null;
        foreach ($rows as $index => $row) {
            $last = $index === count($rows) - 1;
            $arrival = Time::casablancaInput($row['arrival'] ?? null);
            $departure = Time::casablancaInput($row['departure'] ?? null);
            $price = $row['price'] ?? null;
            $city = isset($row['city']) ? $this->em->find(City::class, $row['city']->getId()) : null;
            if (!$city instanceof City || ($departure === null) !== $last
                || ($index === 0 ? ($arrival !== null || $price !== null) : ($arrival === null || $price === null))
            ) {
                throw new \InvalidArgumentException('Missing schedule, city or segment price.');
            }
            $this->em->persist($stop = $trip->appendScheduledStop($city, $arrival, $departure));
            if ($previous !== null) {
                $this->em->persist($trip->addSegment($previous, $stop, $price));
            }
            $previous = $stop;
        }
        $stops = $trip->getStops();
        $trip->quotePortion($stops[0], $stops[count($stops) - 1]);
    }
}
