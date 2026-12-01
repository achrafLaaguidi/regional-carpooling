<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class DemoDataset
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function loadAt(EntityManagerInterface $manager, DateTimeImmutable $reference, bool $deployment = false): void
    {
        $this->assertDatabase($manager, $deployment);
        if (!$this->isEmpty($manager, $deployment)) {
            throw new \RuntimeException('Demonstration data requires an empty domain schema; nothing was loaded.');
        }
        $today = $reference->setTimezone(new DateTimeZone('Africa/Casablanca'))->setTime(0, 0);

        // Approximate coordinates and distances, not values from external APIs.
        $cities = [];
        foreach ([
            ['Agadir', 'agadir', '30.427755', '-9.598107'],
            ['Marrakech', 'marrakech', '31.629472', '-7.981084'],
            ['Casablanca', 'casablanca', '33.573110', '-7.589843'],
            ['Essaouira', 'essaouira', '31.508492', '-9.759504'],
            ['Taroudant', 'taroudant', '30.470282', '-8.876778'],
            ['Tiznit', 'tiznit', '29.697420', '-9.731620'],
            ['Safi', 'safi', '32.299391', '-9.237180'],
            ['Rabat', 'rabat', '34.020882', '-6.841650'],
        ] as [$name, $slug, $latitude, $longitude]) {
            $manager->persist($cities[$slug] = new City($name, $slug, $latitude, $longitude));
        }

        $users = [];
        foreach ([
            ['Yasmine', 'Atlas'], ['Sami', 'Targa'], ['Nora', 'Soussi'], ['Amine', 'Océan'],
            ['Salma', 'Argan'], ['Idriss', 'Souss'], ['Lina', 'Kasbah'], ['Adam', 'Palmier'],
        ] as $idx => [$first, $last]) {
            $date = $today->modify('-60 days');
            $user = new User($first, $last, sprintf('voyageur%02d@example.test', $idx + 1), $date);
            // Only the opt-in deployment can activate its two designated demo members.
            $user->setPasswordHash($this->hasher->hashPassword($user, bin2hex(random_bytes(24))), $date);
            $manager->persist($users[] = $user);
        }

        $vehicles = [];
        foreach ([
            ['Dacia', 'Logan', 'Gris', 4], ['Renault', 'Clio', 'Bleu', 4],
            ['Citroën', 'Berlingo', 'Blanc', 4], ['Peugeot', '208', 'Rouge', 3],
        ] as $idx => [$brand, $model, $color, $capacity]) {
            $manager->persist($vehicles[] = new Vehicle(
                $users[$idx], $brand, $model, $color, sprintf('DEMO-MA-%04d', $idx + 1),
                $capacity, $today->modify('-40 days'),
            ));
        }

        $trips = [];
        foreach ([
            [0, 3, 3, ['agadir', 'marrakech', 'casablanca'], [185, 175], [7500, 6500], [252000, 242000]],
            [1, 3, 5, ['agadir', 'essaouira', 'safi'], [175, 130], [5500, 4500], [175000, 123000]],
            [2, 3, 7, ['marrakech', 'casablanca', 'rabat'], [170, 75], [6500, 3500], [242000, 88000]],
            [3, 2, -7, ['safi', 'essaouira', 'agadir'], [125, 170], [4500, 5500], [123000, 175000]],
            [0, 3, -3, ['agadir', 'taroudant'], [90], [4000], [85000]],
            [1, 3, -2, ['tiznit', 'agadir'], [105], [3501], [94000]],
            [2, 2, 8, ['casablanca', 'safi'], [170], [6000], [240000]],
            [3, 2, 10, ['rabat', 'casablanca'], [75], [3200], [88000]],
        ] as $idx => [$driver, $capacity, $days, $route, $minutes, $prices, $distances]) {
            $firstDeparture = $today->modify(sprintf('%+d days', $days))->setTime(8 + $idx % 3, 15);
            $trip = new Trip($users[$driver], $vehicles[$driver], $capacity, $firstDeparture->modify('-21 days'));
            $manager->persist($trip);
            $previousDeparture = $firstDeparture;
            $lastIndex = count($route) - 1;
            $stops = [];

            foreach ($route as $pos => $city) {
                $arrival = $pos === 0 ? null : $previousDeparture->modify(sprintf('+%d minutes', $minutes[$pos - 1]));
                $departure = $pos === $lastIndex ? null : ($arrival?->modify('+15 minutes') ?? $firstDeparture);
                $manager->persist($stops[$pos] = $trip->addStop($cities[$city], $arrival, $departure));
                if ($pos !== 0) {
                    $manager->persist($trip->addSegment($stops[$pos - 1], $stops[$pos], $prices[$pos - 1], $distances[$pos - 1]));
                }
                $previousDeparture = $departure ?? $previousDeparture;
            }
            if ($idx !== 6) {
                $trip->publish($firstDeparture->modify('-20 days'));
            }

            $trips[] = $trip;
        }

        // The first cancellation happens before the other confirmations on trip 0.
        [$refunded, $refundPayment] = $this->reserve($manager, $trips[0], $users[7], 0, 1, 1, 1, 14);
        $cancelAt = $refunded->getBoardingStop()->getScheduledDepartureAt()->modify('-12 days');
        $refunded->cancel('Annulation anticipée par le passager', $cancelAt);
        $refundPayment->refundTo($refundPayment->getAmountCents(), $cancelAt);

        $this->reserve($manager, $trips[0], $users[4], 0, 1, 2, 2);
        $this->reserve($manager, $trips[0], $users[5], 1, 2, 1, 3);
        $this->reserve($manager, $trips[0], $users[6], 0, 2, 1, 4);
        $this->reserve($manager, $trips[1], $users[0], 0, 1, 2, 5);
        $this->reserve($manager, $trips[1], $users[5], 1, 2, 2, 6);
        $this->reserve($manager, $trips[1], $users[6], 0, 2, 2, 7, null);

        [$completed] = $this->reserve($manager, $trips[3], $users[4], 0, 2, 1, 8);
        $end = $this->completeTrip($trips[3]);
        $completed->complete($end);
        $manager->persist(new Review($completed, $users[4], $users[3], 5, 'Très ponctuel, pause agréable à Essaouira.', $end->modify('+1 hour')));
        $manager->persist(new Review($completed, $users[3], $users[4], 5, 'Communication claire au départ de Safi.', $end->modify('+2 hours')));

        [$cancelled, $cancelPayment] = $this->reserve($manager, $trips[4], $users[6], 0, 1, 1, 9);
        $cancelAt = $cancelled->getBoardingStop()->getScheduledDepartureAt()->modify('-12 hours');
        $trips[4]->cancel($cancelAt);
        $cancelled->cancel('Trajet annulé par le conducteur', $cancelAt);
        $cancelPayment->refundTo($cancelPayment->getAmountCents(), $cancelAt);

        [$partial, $partialPayment] = $this->reserve($manager, $trips[5], $users[7], 0, 1, 1, 10);
        $cancelAt = $partial->getBoardingStop()->getScheduledDepartureAt()->modify('-6 hours');
        $partial->cancel('Annulation tardive par le passager', $cancelAt);
        $partialPayment->refundTo(intdiv($partialPayment->getAmountCents(), 2), $cancelAt);
        $this->completeTrip($trips[5]);
        $this->reserve($manager, $trips[7], $users[5], 0, 1, 1, 11);

        $manager->flush();
    }

    /** @return array{Booking, Payment} */
    private function reserve(
        EntityManagerInterface $manager,
        Trip $trip,
        User $passenger,
        int $from,
        int $to,
        int $seats,
        int $number,
        ?int $daysBefore = 11,
    ): array {
        $stops = $trip->getStops();
        $departure = $stops[$from]->getScheduledDepartureAt();
        if ($departure === null) {
            throw new \LogicException('Fixture boarding stop is not a departure.');
        }
        $created = $departure->modify('-15 days');
        $reference = sprintf('DEMO-%03d', $number);
        $manager->persist($booking = new Booking($trip, $passenger, $stops[$from], $stops[$to], $seats, $reference, $created));
        $manager->persist($payment = new Payment($booking, 'SIM-'.$reference, $created));
        if ($daysBefore !== null) {
            $confirmed = $departure->modify(sprintf('-%d days', $daysBefore));
            $booking->confirm($confirmed);
            $payment->markPaid($confirmed);
        }

        return [$booking, $payment];
    }

    private function completeTrip(Trip $trip): DateTimeImmutable
    {
        $stops = $trip->getStops();
        $start = $stops[0]->getScheduledDepartureAt();
        $end = $stops[count($stops) - 1]->getScheduledArrivalAt();
        if ($start === null || $end === null) {
            throw new \LogicException('Fixture needs a complete itinerary.');
        }
        $trip->start($start);
        $trip->complete($end);

        return $end;
    }

    public function assertDatabase(EntityManagerInterface $manager, bool $deployment): void
    {
        $identity = $manager->getConnection()->fetchAssociative("SELECT DATABASE() AS db, SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS account");
        $allowed = $deployment ? ['regional_carpooling_demo' => 'regional_carpooling_demo_app'] : [
            'regional_carpooling' => 'regional_carpooling_app',
            'regional_carpooling_test' => 'regional_carpooling_test',
        ];
        if ($identity === false || !isset($allowed[$identity['db']]) || $identity['account'] !== $allowed[$identity['db']]) {
            throw new \RuntimeException('Demonstration data is restricted to the dedicated databases.');
        }
    }

    public function isEmpty(EntityManagerInterface $manager, bool $lock = false): bool
    {
        $db = $manager->getConnection();
        if ($lock && !$db->isTransactionActive()) {
            throw new \LogicException('Checking the deployment seed requires a transaction.');
        }
        $tables = array_unique(array_map(static fn ($metadata) => $metadata->getTableName(), $manager->getMetadataFactory()->getAllMetadata()));
        sort($tables);
        foreach ($tables as $table) {
            if ($table === 'map_provider_quota') {
                continue;
            }
            if ($db->fetchOne('SELECT 1 FROM '.$db->quoteSingleIdentifier($table).' LIMIT 1'.($lock ? ' FOR UPDATE' : '')) !== false) {
                return false;
            }
        }

        return true;
    }
}
