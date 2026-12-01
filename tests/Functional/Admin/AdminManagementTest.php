<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Admin\DraftWriter;
use App\Entity\{City, Trip, Vehicle};
use App\Repository\BookingRepository;
use App\Service\{
    AvailabilityService, BookingService, PaymentService, PricingService,
    SuccessfulPaymentSimulator, TripLifecycleService, TripTransaction
};
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class AdminManagementTest extends AdminWebTestCase
{
    public function testProfileUpdatesOnlyNamedFieldsAndNeverRendersHash(): void
    {
        $this->loginAs();
        $before = $this->db->fetchAssociative('SELECT roles, email, password FROM app_user WHERE id = ?', [$this->memberId]);
        $this->browser->request('GET', $this->crud('user'));
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($before['password'], $this->browser->getResponse()->getContent());
        $this->browser->request('GET', $this->url('admin_dashboard_user_detail', ['entityId' => $this->memberId]));
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($before['password'], $this->browser->getResponse()->getContent());

        $url = $this->url('admin_manage_user', ['id' => $this->memberId]);
        $page = $this->browser->request('GET', $url);
        $form = $page->selectButton('Enregistrer')->form([
            'admin_change[firstName]' => 'Prénom sûr', 'admin_change[lastName]' => 'Nom sûr',
        ]);
        $values = $form->getPhpValues();
        $values['admin_change']['roles'] = ['ROLE_ADMIN'];
        $values['admin_change']['password'] = 'unexpected';
        $this->browser->request('POST', $url, $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Compte', $this->db->fetchOne('SELECT first_name FROM app_user WHERE id = ?', [$this->memberId]));

        $this->submitChange($url, ['admin_change[firstName]' => 'Prénom sûr', 'admin_change[lastName]' => 'Nom sûr']);
        self::assertResponseRedirects($this->crud('user'), 303);
        self::assertSame('Prénom sûr', $this->db->fetchOne('SELECT first_name FROM app_user WHERE id = ?', [$this->memberId]));
        self::assertSame($before, $this->db->fetchAssociative('SELECT roles, email, password FROM app_user WHERE id = ?', [$this->memberId]));
    }

    public function testCityValidationAndOnlyUnusedCitiesCanBeDeletedWithCsrf(): void
    {
        $this->loginAs();
        $new = $this->url('admin_manage_city_new');
        $fields = ['admin_change[name]' => 'Ville fictive', 'admin_change[slug]' => 'ville-fictive',
            'admin_change[latitude]' => '33.123456', 'admin_change[longitude]' => '-8.321000'];
        $this->submitChange($new, array_replace($fields, ['admin_change[slug]' => 'agadir']));
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($new, array_replace($fields, ['admin_change[latitude]' => '91']));
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($new, $fields);
        self::assertResponseRedirects($this->crud('city'), 303);

        $id = (int) $this->db->fetchOne("SELECT id FROM city WHERE slug = 'ville-fictive'");
        self::assertGreaterThan(0, $id);
        $this->submitChange($this->url('admin_manage_city', ['id' => $id]), ['admin_change[name]' => 'Ville renommée']);
        self::assertResponseRedirects($this->crud('city'), 303);
        self::assertSame('Ville renommée', $this->db->fetchOne('SELECT name FROM city WHERE id = ?', [$id]));

        $used = (int) $this->db->fetchOne("SELECT id FROM city WHERE slug = 'agadir'");
        $this->submitChange($this->url('admin_remove_city_confirm', ['id' => $used]), [], 'Confirmer la suppression');
        self::assertResponseStatusCodeSame(422);
        $remove = $this->url('admin_remove_city_confirm', ['id' => $id]);
        $this->browser->request('GET', $remove);
        self::assertResponseIsSuccessful();
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM city WHERE id = ?', [$id]));
        $this->browser->request('POST', $remove, ['admin_change' => ['_token' => 'invalid-token']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM city WHERE id = ?', [$id]));
        $this->submitChange($remove, [], 'Confirmer la suppression');
        self::assertResponseRedirects($this->crud('city'), 303);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM city WHERE id = ?', [$id]));
    }

    public function testVehicleCreateAndEditCannotAlterOwnerOrCapacity(): void
    {
        $this->loginAs();
        $new = $this->url('admin_manage_vehicle_new');
        $fields = ['admin_change[owner]' => (string) $this->memberId, 'admin_change[brand]' => 'Dacia',
            'admin_change[model]' => 'Essai local', 'admin_change[color]' => 'Bleu',
            'admin_change[registration]' => 'demo-test-999', 'admin_change[capacity]' => '3'];
        $this->submitChange($new, array_replace($fields, ['admin_change[capacity]' => '0']));
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($new, $fields);
        self::assertResponseRedirects($this->crud('vehicle'), 303);
        $id = (int) $this->db->fetchOne("SELECT id FROM vehicle WHERE registration_number = 'DEMOTEST999'");
        self::assertGreaterThan(0, $id);

        $edit = $this->url('admin_manage_vehicle', ['id' => $id]);
        $form = $this->browser->request('GET', $edit)->selectButton('Enregistrer')->form();
        $data = $form->getPhpValues();
        $data['admin_change']['owner'] = (string) $this->adminId;
        $data['admin_change']['capacity'] = '1';
        $this->browser->request('POST', $edit, $data);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($edit, ['admin_change[color]' => 'Blanc']);
        self::assertResponseRedirects($this->crud('vehicle'), 303);
        $row = $this->db->fetchAssociative('SELECT owner_id, passenger_capacity, color FROM vehicle WHERE id = ?', [$id]);
        self::assertSame($this->memberId, (int) $row['owner_id']);
        self::assertSame(3, (int) $row['passenger_capacity']);
        self::assertSame('Blanc', $row['color']);

        $used = (int) $this->db->fetchOne('SELECT MIN(vehicle_id) FROM trip');
        $this->submitChange($this->url('admin_remove_vehicle_confirm', ['id' => $used]), [], 'Confirmer la suppression');
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($this->url('admin_remove_vehicle_confirm', ['id' => $id]), [], 'Confirmer la suppression');
        self::assertResponseRedirects($this->crud('vehicle'), 303);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM vehicle WHERE id = ?', [$id]));
    }

    public function testDraftCanBeBuiltButProtectedFieldsAndInvalidSchedulesAreRejected(): void
    {
        $this->loginAs();
        $vehicle = $this->db->fetchAssociative('SELECT id, owner_id FROM vehicle ORDER BY id LIMIT 1');
        $new = $this->url('admin_manage_trip_new');
        $values = ['admin_change[vehicle]' => (string) $vehicle['id'], 'admin_change[driver]' => (string) $vehicle['owner_id'],
            'admin_change[capacity]' => '2'];
        $this->submitChange($new, array_replace($values, ['admin_change[driver]' => (string) $this->memberId]));
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($new, array_replace($values, ['admin_change[capacity]' => '99']));
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($new, $values);
        self::assertResponseRedirects($this->crud('trip'), 303);
        $trip = (int) $this->db->fetchOne('SELECT MAX(id) FROM trip');
        self::assertSame('draft', $this->db->fetchOne('SELECT status FROM trip WHERE id = ?', [$trip]));
        $params = ['id' => $trip];

        $capacity = $this->url('admin_manage_trip', $params);
        $data = $this->browser->request('GET', $capacity)->selectButton('Enregistrer')->form()->getPhpValues();
        $data['admin_change']['status'] = 'published';
        $this->browser->request('POST', $capacity, $data);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($capacity, ['admin_change[capacity]' => '3']);
        self::assertResponseRedirects($this->crud('trip'), 303);
        self::assertSame(3, (int) $this->db->fetchOne('SELECT seat_capacity FROM trip WHERE id = ?', [$trip]));

        $zone = new DateTimeZone('Africa/Casablanca');
        $when = static fn (string $time) => (new DateTimeImmutable('2026-12-15 '.$time, $zone))->format('Y-m-d\TH:iP');
        $city = (string) $this->db->fetchOne("SELECT id FROM city WHERE slug = 'agadir'");
        $next = (string) $this->db->fetchOne("SELECT id FROM city WHERE slug = 'marrakech'");
        $stop = $this->url('admin_manage_stop_new', $params);
        $this->submitChange($stop, ['admin_change[city]' => $city, 'admin_change[departure]' => $when('08:30')]);
        self::assertResponseRedirects($this->crud('trip'), 303);
        $this->submitChange($stop, ['admin_change[city]' => $city, 'admin_change[arrival]' => $when('11:30')]);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($stop, ['admin_change[city]' => $next, 'admin_change[arrival]' => $when('07:30')]);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($stop, ['admin_change[city]' => $next, 'admin_change[arrival]' => $when('11:30')]);
        self::assertResponseRedirects($this->crud('trip'), 303);

        $segment = $this->url('admin_manage_segment_new', $params);
        $this->submitChange($segment, ['admin_change[position]' => '1', 'admin_change[price]' => '7500']);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($segment, ['admin_change[position]' => '0', 'admin_change[price]' => '7500.5']);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($segment, ['admin_change[position]' => '0', 'admin_change[price]' => '7500']);
        self::assertResponseRedirects($this->crud('trip'), 303);

        $segmentId = (int) $this->db->fetchOne('SELECT id FROM trip_segment WHERE trip_id = ?', [$trip]);
        $edit = $this->url('admin_manage_segment', ['id' => $segmentId]);
        $data = $this->browser->request('GET', $edit)->selectButton('Enregistrer')->form()->getPhpValues();
        $data['admin_change']['trip'] = (string) $this->db->fetchOne('SELECT MIN(id) FROM trip');
        $this->browser->request('POST', $edit, $data);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($edit, ['admin_change[price]' => '7555']);
        self::assertResponseRedirects($this->crud('trip_segment'), 303);
        self::assertSame(7555, (int) $this->db->fetchOne('SELECT price_cents FROM trip_segment WHERE id = ?', [$segmentId]));

        $stopId = (int) $this->db->fetchOne('SELECT id FROM trip_stop WHERE trip_id = ? AND position=1', [$trip]);
        $edit = $this->url('admin_manage_stop', ['id' => $stopId]);
        $this->submitChange($edit, ['admin_change[arrival]' => $when('08:00')]);
        self::assertResponseStatusCodeSame(422);
        $this->submitChange($edit, ['admin_change[arrival]' => $when('11:45')]);
        self::assertResponseRedirects($this->crud('trip_stop'), 303);
        $utc = (new DateTimeImmutable('2026-12-15 11:45', $zone))->setTimezone(new DateTimeZone('UTC'));
        self::assertSame($utc->format('Y-m-d H:i:s'), $this->db->fetchOne('SELECT scheduled_arrival_at FROM trip_stop WHERE id = ?', [$stopId]));
    }

    public function testLockedTripsAndHistoricalEntitiesCannotBeMutated(): void
    {
        $this->loginAs();
        foreach (['user', 'booking', 'payment', 'review', 'trip', 'trip_stop', 'trip_segment'] as $page) {
            $table = self::TABLE_BY_PAGE[$page];
            $before = $this->db->fetchAllAssociative("SELECT * FROM $table ORDER BY id");
            foreach (['new', 'edit', 'delete', 'batch_delete'] as $action) {
                $input = ['status' => 'cancelled', 'rating' => 1];
                if ($action === 'batch_delete') {
                    $input = [
                        EA::BATCH_ACTION_NAME => 'batchDelete',
                        EA::ENTITY_FQCN => 'App\\Entity\\'.str_replace(' ', '', ucwords(str_replace('_', ' ', $page))),
                        EA::BATCH_ACTION_ENTITY_IDS => [$before[0]['id']],
                        EA::BATCH_ACTION_CSRF_TOKEN => 'unused-for-disabled-action',
                    ];
                }
                $this->browser->request('POST', $this->crud($page, $action), $input);
                self::assertResponseStatusCodeSame(403);
            }
            self::assertSame($before, $this->db->fetchAllAssociative("SELECT * FROM $table ORDER BY id"));
        }

        $published = (int) $this->db->fetchOne("SELECT MIN(id) FROM trip WHERE status = 'published' AND itinerary_locked_at IS NULL");
        $cancelled = $this->db->fetchAssociative("SELECT trip_id, boarding_stop_id FROM booking WHERE reference='DEMO-009'");
        self::assertNotNull($this->db->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$cancelled['trip_id']]));
        $segment = (int) $this->db->fetchOne('SELECT MIN(id) FROM trip_segment WHERE trip_id = ?', [$cancelled['trip_id']]);
        foreach ([
            ['admin_manage_trip', $published],
            ['admin_manage_trip', (int) $cancelled['trip_id']],
            ['admin_manage_stop_new', (int) $cancelled['trip_id']],
            ['admin_manage_stop', (int) $cancelled['boarding_stop_id']],
            ['admin_manage_segment', $segment],
        ] as [$route, $id]) {
            $url = $this->url($route, ['id' => $id]);
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(403);
            $this->browser->request('POST', $url, ['admin_change' => ['capacity' => 1, 'price' => 1]]);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testStaleItineraryFormCannotChangePriceAfterFirstBooking(): void
    {
        $this->loginAs();
        $draft = $this->db->fetchAssociative("SELECT id, driver_id FROM trip WHERE status = 'draft'");
        $trip = $draft['id'];
        $segment = $this->db->fetchAssociative('SELECT id, from_stop_id, to_stop_id, price_cents FROM trip_segment WHERE trip_id = ?', [$trip]);
        $url = $this->url('admin_manage_segment', ['id' => $segment['id']]);
        $form = $this->browser->request('GET', $url)->selectButton('Enregistrer')->form(['admin_change[price]' => '9900']);
        self::assertResponseIsSuccessful();

        $bookingId = $this->publishAndBook($draft['driver_id'], $trip, $segment['from_stop_id'], $segment['to_stop_id']);
        $this->browser->submit($form);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($segment['price_cents'], $this->db->fetchOne('SELECT price_cents FROM trip_segment WHERE id = ?', [$segment['id']]));
        self::assertSame($segment['price_cents'], $this->db->fetchOne('SELECT total_price_cents FROM booking WHERE id = ?', [$bookingId]));
        self::assertNotNull($this->db->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$trip]));
    }

    public function testStaleDeleteFormCannotRemoveCityReferencedByNewBooking(): void
    {
        $this->loginAs();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($city = new City('Ville temporaire', 'ville-temporaire'));
        $em->flush();
        $cityId = $city->getId();
        $url = $this->url('admin_remove_city_confirm', ['id' => $cityId]);
        $form = $this->browser->request('GET', $url)->selectButton('Confirmer la suppression')->form();
        self::assertResponseIsSuccessful();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $vehicle = $em->getRepository(Vehicle::class)->findOneBy([], ['id' => 'ASC']);
        $driver = $vehicle->getOwner();
        $em->persist($trip = new Trip($driver, $vehicle, 1, new DateTimeImmutable('2026-11-30T12:00:00Z')));
        $em->persist($first = $trip->addStop($em->find(City::class, $cityId), null, new DateTimeImmutable('2026-12-04T08:00:00Z')));
        $em->persist($last = $trip->addStop($em->getRepository(City::class)->findOneBy(['slug' => 'marrakech']), new DateTimeImmutable('2026-12-04T11:00:00Z'), null));
        $em->persist($trip->addSegment($first, $last, 8000));
        $em->flush();
        $bookingId = $this->publishAndBook($driver->getId(), $trip->getId(), $first->getId(), $last->getId());

        $this->browser->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($cityId, $this->db->fetchOne(
            'SELECT c.id FROM city c JOIN trip_stop s ON s.city_id = c.id JOIN booking b ON b.boarding_stop_id = s.id WHERE b.id = ?',
            [$bookingId],
        ));
    }

    private function publishAndBook(int $driver, int $trip, int $from, int $to): int
    {
        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $repo = $container->get(BookingRepository::class);
        $clock = new MockClock('2026-12-01T12:00:00Z');
        $transactions = new TripTransaction($em);
        $payment = new PaymentService($em, new SuccessfulPaymentSimulator());
        $passenger = (int) $this->db->fetchOne("SELECT id FROM app_user WHERE email = 'voyageur05@example.test'");
        (new TripLifecycleService($transactions, $repo, $payment, $clock))->publish($driver, $trip);

        return (new BookingService($transactions, new AvailabilityService($repo, $clock), new PricingService(), $payment, $em, $clock))
            ->reserve($passenger, $trip, $from, $to, 1)
            ->getId();
    }

    public function testDraftWriterReadsAConcurrentLockInsteadOfTrustingManagedState(): void
    {
        $container = self::getContainer();
        $id = (int) $this->db->fetchOne("SELECT id FROM trip WHERE status = 'draft'");
        $trip = $container->get(EntityManagerInterface::class)->find(Trip::class, $id);
        $writer = $container->get(DraftWriter::class);
        $writer->assertEditable($trip);
        // Model the committed change without refreshing Doctrine's managed object.
        $this->db->executeStatement('UPDATE trip SET published_at = created_at, itinerary_locked_at = created_at WHERE id = ?', [$id]);
        $this->expectException(AccessDeniedException::class);
        $writer->write($trip, static function (): void {
            self::fail('A stale draft must never reach persistence.');
        });
    }
}
