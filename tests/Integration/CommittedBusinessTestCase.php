<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\{City, Trip, User, Vehicle};
use App\Enum\BusinessError;
use App\Exception\BusinessRuleViolation;
use App\Repository\BookingRepository;
use App\Service\{
    AvailabilityService, BookingService, CancellationService, PaymentService, PaymentSimulator,
    PricingService, ReviewService, SuccessfulPaymentSimulator, TripLifecycleService, TripTransaction
};
use DateTimeImmutable;
use Doctrine\DBAL\{Connection, DriverManager};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

abstract class CommittedBusinessTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    protected Connection $observer;
    protected MockClock $clock;
    /** @var list<array{trip: int, driver: int, riders: list<int>, cities: list<int>, vehicle: int, stops: list<int>}> */
    private array $fixtures = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $params = $this->em->getConnection()->getParams();
        if ((string) ($params['port'] ?? '') === '1') {
            self::markTestSkipped('A dedicated MySQL test database is required.');
        }
        $this->observer = DriverManager::getConnection($params);
        $this->assertTestConnection($this->observer);
        $this->assertTestConnection($this->em->getConnection());
        $this->clock = new MockClock('2026-12-01T12:00:00Z');
    }

    private function assertTestConnection(Connection $db): void
    {
        self::assertSame(
            ['db' => 'regional_carpooling_test', 'account' => 'regional_carpooling_test'],
            $db->fetchAssociative("SELECT DATABASE() AS db, SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS account"),
        );
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->observer)) {
                $this->assertTestConnection($this->observer);
                foreach (array_reverse($this->fixtures) as $fixture) {
                    $this->observer->transactional(function (Connection $db) use ($fixture): void {
                        foreach (['booking_request', 'review', 'payment'] as $table) {
                            $db->executeStatement("DELETE FROM $table WHERE booking_id IN (SELECT id FROM booking WHERE trip_id = ?)", [$fixture['trip']]);
                        }
                        foreach (['booking', 'trip_segment', 'trip_stop'] as $table) {
                            $db->executeStatement("DELETE FROM $table WHERE trip_id = ?", [$fixture['trip']]);
                        }
                        $db->delete('trip', ['id' => $fixture['trip']]);
                        $db->delete('vehicle', ['id' => $fixture['vehicle']]);
                        foreach ($fixture['cities'] as $id) {
                            $db->delete('city', ['id' => $id]);
                        }
                        foreach ([$fixture['driver'], ...$fixture['riders']] as $id) {
                            $db->delete('app_user', ['id' => $id]);
                        }
                    });
                }
                $this->observer->close();
            }
        } finally {
            parent::tearDown();
        }
    }

    /** @return array{trip: int, driver: int, riders: list<int>, cities: list<int>, vehicle: int, stops: list<int>} */
    protected function fixture(int $capacity = 2, int $firstPrice = 7500, int $secondPrice = 6000, bool $publish = true, bool $complete = true, int $stopCount = 3, int $riderCount = 3): array
    {
        $tag = bin2hex(random_bytes(6));
        $created = new DateTimeImmutable('2026-12-01T08:00:00Z');
        $departure = new DateTimeImmutable('2026-12-04T08:00:00Z');
        $people = $cities = [];
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 4]);

        for ($number = 0; $number <= $riderCount; ++$number) {
            $person = new User('Membre', 'Fictif', "biz-$tag-$number@example.test", $created, $number === 3 ? ['ROLE_ADMIN'] : []);
            $person->setPasswordHash($hash, $created);
            $this->em->persist($people[] = $person);
        }
        foreach (array_slice(['Agadir', 'Marrakech', 'Casablanca', 'Rabat', 'Kenitra', 'Tanger'], 0, $stopCount) as $name) {
            $this->em->persist($cities[] = new City($name, strtolower($name).'-'.$tag));
        }
        $this->em->persist($vehicle = new Vehicle($people[0], 'Dacia', 'Logan', 'Gris', 'BIZ'.$tag, $capacity, $created));
        $this->em->persist($trip = new Trip($people[0], $vehicle, $capacity, $created));
        $stops = [];
        foreach ($cities as $index => $city) {
            $scheduled = $departure->modify(sprintf('+%d hours', 3 * $index));
            $arrival = match (true) {
                $index === 0 => null,
                $index === $stopCount - 1 => $scheduled,
                default => $scheduled->modify('-15 minutes'),
            };
            $this->em->persist($stops[] = $trip->addStop($city, $arrival, $index === $stopCount - 1 ? null : $scheduled));
            if ($index > 0 && ($complete || $index === 1)) {
                $this->em->persist($trip->addSegment($stops[$index - 1], $stops[$index], $index === 1 ? $firstPrice : $secondPrice));
            }
        }
        $this->em->flush();
        $fixture = [
            'trip' => $trip->getId(), 'driver' => $people[0]->getId(), 'vehicle' => $vehicle->getId(),
            'cities' => array_map(static fn (City $city): int => $city->getId(), $cities),
            'riders' => array_map(static fn (User $user): int => $user->getId(), array_slice($people, 1)),
            'stops' => array_map(static fn ($stop): int => $stop->getId(), $stops),
        ];
        $this->fixtures[] = $fixture;
        if ($publish) {
            $this->lifecycle()->publish($fixture['driver'], $fixture['trip']);
        }

        return $fixture;
    }

    protected function booking(?PaymentSimulator $simulator = null): BookingService
    {
        return new BookingService(
            new TripTransaction($this->em), $this->availability(), new PricingService(),
            $this->payments($simulator), $this->em, $this->clock,
        );
    }

    protected function availability(): AvailabilityService
    {
        return new AvailabilityService($this->repository(), $this->clock);
    }

    protected function cancellations(): CancellationService
    {
        return new CancellationService(new TripTransaction($this->em), $this->repository(), $this->payments(), $this->clock);
    }

    protected function lifecycle(): TripLifecycleService
    {
        return new TripLifecycleService(new TripTransaction($this->em), $this->repository(), $this->payments(), $this->clock);
    }

    protected function reviews(): ReviewService
    {
        return new ReviewService(new TripTransaction($this->em), $this->repository(), $this->em, $this->clock);
    }

    protected function rejects(BusinessError $reason, callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected business rejection: '.$reason->value);
        } catch (BusinessRuleViolation $exception) {
            self::assertSame($reason, $exception->reason);
        }
        self::assertFalse($this->em->getConnection()->isTransactionActive());
    }

    private function repository(): BookingRepository
    {
        return self::getContainer()->get(BookingRepository::class);
    }

    private function payments(?PaymentSimulator $simulator = null): PaymentService
    {
        return new PaymentService($this->em, $simulator ?? new SuccessfulPaymentSimulator());
    }
}
