<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\{City, User};
use App\Service\{BookingService, DraftTripEditor, TripLifecycleService};
use App\Tests\Functional\Admin\AdminWebTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\{Clock, ClockInterface, MockClock};

final class PublicProductTest extends AdminWebTestCase
{
    private const KEY = '11111111-1111-4111-8111-111111111111';
    private ClockInterface $previousClock;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->previousClock = Clock::get();
        Clock::set($this->clock = new MockClock('2026-12-01T12:00:00Z'));
        parent::setUp();
    }

    protected function tearDown(): void
    {
        Clock::set($this->previousClock);
        parent::tearDown();
    }

    public function testSearchUsesCasablancaBoardingDateDirectionAndPortionPrice(): void
    {
        $this->clock->modify('2026-01-01T12:00:00Z');
        $driver = $this->fixtureUser(1);
        $vehicle = (int) $this->db->fetchOne('SELECT id FROM vehicle WHERE owner_id = ?', [$driver]);
        $cities = ['rabat', 'agadir', 'marrakech'];
        $trip = $this->serviceTrip($driver, $vehicle, $cities, '2026-01-03T23:00+01:00', '2026-01-03T23:50+01:00', '2026-01-04T00:05+01:00', '2026-01-04T02:00+01:00');
        $first = $this->fixtureUser(5);
        [$a, $b] = $this->stops($trip);
        self::getContainer()->get(BookingService::class)->reserve($first, $trip, $a, $b, 2);
        $this->search('agadir', 'marrakech', '2026-01-04', 2);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('article', '45,00 MAD');
        self::assertSelectorTextContains('article', '04/01/2026 00:05');
        self::assertSelectorTextContains('article', 'Rabat → Agadir → Marrakech');
        $this->search('agadir', 'marrakech', '2026-01-03', 2);
        self::assertSelectorTextContains('main', 'Aucun trajet');
        $this->search('marrakech', 'agadir', '2026-01-04', 2);
        self::assertSelectorTextContains('main', 'Aucun trajet');
        $this->search('rabat', 'agadir', '2026-01-03');
        self::assertSelectorTextContains('main', 'Aucun trajet');
        $this->search('agadir', 'agadir', '2026-01-04');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'deux villes différentes');
        self::assertSelectorExists('select#trip_search_destination[aria-invalid="true"][aria-describedby~="trip_search_destination_error1"]');
        self::assertSelectorTextContains('#trip_search_destination_error1', 'deux villes différentes');
    }

    public function testSearchPaginationDoesNotRepeatTrips(): void
    {
        $driver = $this->fixtureUser(1);
        $vehicle = (int) $this->db->fetchOne('SELECT id FROM vehicle WHERE owner_id = ?', [$driver]);
        for ($i = 0; $i < 13; ++$i) {
            $this->serviceTrip($driver, $vehicle, ['rabat', 'agadir', 'marrakech'],
                self::local('2026-12-15T08:00'), self::local('2026-12-15T09:00'), self::local('2026-12-15T09:15'), self::local('2026-12-15T10:00'));
        }
        $this->search('rabat', 'agadir', '2026-12-15');
        self::assertSelectorCount(12, 'article');
        $links = $this->browser->getCrawler()->filter('article h3 a')->each(static fn ($node): string => $node->attr('href'));
        $this->browser->clickLink('Page suivante');
        self::assertSelectorCount(1, 'article');
        self::assertNotContains($this->browser->getCrawler()->filter('article h3 a')->attr('href'), $links);
        self::assertSelectorNotExists('[rel=next]');
    }

    public function testEmptyPagesRetainNavigationAndDashboardActions(): void
    {
        $this->signIn($this->memberId);
        $this->browser->request('GET', '/conducteur?view=history&page=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.empty-state strong');
        self::assertSelectorExists('main a[href="/conducteur/trajets/nouveau"]');
        self::assertSelectorExists('main a[href="/conducteur/vehicules/nouveau"]');
        self::assertSelectorExists('a[rel="prev"][href="/conducteur?view=history&page=1"]');

        $this->browser->request('GET', '/passager?view=history&page=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.empty-state strong');
        self::assertSelectorExists('main a[href="/trajets"]');
        self::assertSelectorExists('a[rel="prev"][href="/passager?view=history&page=1"]');

        $trip = $this->freeTrip();
        $this->signIn($this->fixtureUser(3));
        $path = '/conducteur/trajets/'.$trip;
        $this->browser->request('GET', $path.'?page=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-state', 'Aucun passager');
        self::assertSelectorExists('a[rel="prev"][href="'.$path.'?page=1"]');
        $this->browser->clickLink('Page précédente');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[rel="prev"]');

        $path = '/membres/'.$this->memberId;
        $this->browser->request('GET', $path.'?page=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-state', 'Aucun avis');
        self::assertSelectorExists('a[rel="prev"][href="'.$path.'?page=1"]');
        $this->browser->clickLink('Page précédente');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[rel="prev"]');
    }

    public function testBookingRequiresAuthenticationCsrfAndOffersIdempotentSimulatedPayment(): void
    {
        $trip = $this->freeTrip();
        [$a, $b] = $this->stops($trip);
        $url = '/trajets/'.$trip.'/reserver';
        $this->browser->request('POST', $url);
        self::assertResponseRedirects('/connexion');
        $this->signIn($this->memberId);
        $this->browser->request('GET', '/trajets/'.$trip.'?from='.$a.'&to='.$b);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Paiement simulé');
        $form = $this->browser->getCrawler()->filter('form[data-booking-request]')->form()->getPhpValues();
        $form['booking']['operationId'] = self::KEY;
        $invalid = $form;
        unset($invalid['booking']['_token']);
        $this->browser->request('POST', $url, $invalid);
        self::assertResponseStatusCodeSame(422);
        $invalid = $form;
        $invalid['booking'] += ['price' => 1, 'passengerId' => $this->adminId];
        $this->browser->request('POST', $url, $invalid);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->db->fetchOne('SELECT COUNT(*) FROM booking WHERE trip_id = ?', [$trip]));

        $this->browser->request('POST', $url, $form + ['passengerId' => $this->adminId, 'price' => 1]);
        $id = (int) $this->db->fetchOne('SELECT id FROM booking WHERE trip_id = ?', [$trip]);
        $detail = '/passager/reservations/'.$id;
        self::assertResponseRedirects($detail, 303);
        $this->browser->request('POST', $url, $form);
        self::assertResponseRedirects($detail, 303);
        $changed = $form;
        $changed['booking']['quantity'] = '2';
        $this->browser->request('POST', $url, $changed);
        self::assertResponseStatusCodeSame(409);
        self::assertSame([['passenger_id' => $this->memberId, 'total_price_cents' => 6500, 'amount_cents' => 6500, 'status' => 'paid']],
            $this->db->fetchAllAssociative('SELECT b.passenger_id, b.total_price_cents, p.amount_cents, p.status FROM booking b JOIN payment p ON p.booking_id = b.id WHERE b.trip_id = ?', [$trip]));
        $this->browser->request('GET', $detail);
        self::assertSelectorTextContains('main', 'Paiement simulé');
        $this->signIn($this->adminId);
        $this->browser->request('GET', $detail);
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('POST', $detail.'/annuler', ['reason' => 'Non propriétaire']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testDriverOwnsVehicleAndDraftAndCompletesBookingBeforeReview(): void
    {
        $this->signIn($this->memberId);
        $this->browser->request('GET', '/conducteur/vehicules/nouveau');
        $this->browser->submitForm('Enregistrer le véhicule', [
            'vehicle[brand]' => 'Test', 'vehicle[model]' => 'Locale', 'vehicle[color]' => 'Bleu',
            'vehicle[registration]' => 'TST 7854', 'vehicle[capacity]' => '3',
        ]);
        self::assertResponseRedirects('/conducteur', 303);
        $vehicle = (int) $this->db->fetchOne('SELECT id FROM vehicle WHERE owner_id = ?', [$this->memberId]);
        $this->browser->request('GET', '/conducteur/trajets/nouveau');
        $draft = $this->formValues('Enregistrer le brouillon');
        $draft['draft_trip']['vehicle'] = (string) $vehicle;
        $draft['draft_trip']['capacity'] = '2';
        $draft['draft_trip']['stops'] = [
            ['city' => $this->city('rabat'), 'departure' => self::local('2026-12-12T08:00'), 'arrival' => '', 'price' => ''],
            ['city' => $this->city('agadir'), 'departure' => self::local('2026-12-12T10:15'), 'arrival' => self::local('2026-12-12T10:00'), 'price' => '3100'],
            ['city' => $this->city('marrakech'), 'departure' => '', 'arrival' => self::local('2026-12-12T12:00'), 'price' => '2600'],
        ];
        $this->browser->request('POST', '/conducteur/trajets/nouveau', $draft);
        $trip = (int) $this->db->fetchOne('SELECT id FROM trip WHERE driver_id = ?', [$this->memberId]);
        $path = '/conducteur/trajets/'.$trip;
        self::assertResponseRedirects($path, 303);

        $this->browser->request('GET', $path.'/modifier');
        $edit = $this->formValues('Enregistrer le brouillon');
        $oldStops = $this->stops($trip);
        $bad = $edit;
        $bad['draft_trip']['stops'][2]['arrival'] = self::local('2026-12-12T09:00');
        $this->browser->request('POST', $path.'/modifier', $bad);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($oldStops, $this->stops($trip));

        $edit['draft_trip']['stops'][1]['price'] = '3200';
        $this->browser->request('POST', $path.'/modifier', $edit);
        self::assertResponseRedirects($path, 303);
        $this->browser->followRedirect();
        self::assertSelectorTextContains('main', '32,00 MAD');
        $this->browser->submitForm('Publier');
        self::assertResponseRedirects($path, 303);
        self::assertSame('published', $this->tripStatus($trip));

        $passenger = $this->fixtureUser(5);
        [$a, $b] = $this->stops($trip);
        $booking = self::getContainer()->get(BookingService::class)->reserve($passenger, $trip, $a, $b, 1, self::KEY)->getId();
        self::assertNotNull($this->db->fetchOne('SELECT itinerary_locked_at FROM trip WHERE id = ?', [$trip]));
        $this->browser->request('POST', $path.'/modifier', $edit);
        self::assertResponseStatusCodeSame(403);

        $this->signIn($this->adminId);
        $this->browser->request('GET', '/conducteur/vehicules/'.$vehicle.'/modifier');
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('POST', $path.'/annuler', ['reason' => 'Non propriétaire']);
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('GET', '/reservations/'.$booking.'/avis');
        self::assertResponseStatusCodeSame(404);

        $this->signIn($passenger);
        $this->browser->request('GET', '/reservations/'.$booking.'/avis');
        self::assertResponseStatusCodeSame(403);
        $this->signIn($this->memberId);
        $this->clock->modify(self::local('2026-12-12T08:00'));
        $this->browser->request('GET', $path);
        self::assertSelectorTextContains('main', 'Rabat → Agadir');
        self::assertSelectorTextNotContains('main', 'voyageur05@example.test');
        $this->browser->submitForm('Démarrer');
        self::assertResponseRedirects($path, 303);
        self::assertSame('in_progress', $this->tripStatus($trip));

        $this->clock->modify(self::local('2026-12-12T12:00'));
        $this->browser->request('GET', $path);
        $this->browser->submitForm('Terminer');
        self::assertResponseRedirects($path, 303);
        self::assertSame('completed', $this->tripStatus($trip));

        $this->signIn($passenger);
        $review = '/reservations/'.$booking.'/avis';
        $this->browser->request('GET', $review);
        $input = $this->formValues('Publier mon avis');
        $input['review']['rating'] = '5';
        $input['review']['comment'] = '<em>Très ponctuel</em>';
        $tampered = $input;
        $tampered['review']['recipient'] = $this->adminId;
        $this->browser->request('POST', $review, $tampered);
        self::assertResponseStatusCodeSame(422);
        $this->browser->request('POST', $review, $input);
        self::assertResponseRedirects('/passager/reservations/'.$booking, 303);
        $this->browser->request('POST', $review, $input);
        self::assertResponseRedirects('/passager/reservations/'.$booking, 303);
        self::assertSame([$this->memberId], $this->db->fetchFirstColumn('SELECT recipient_id FROM review WHERE booking_id = ?', [$booking]));
        $this->browser->request('GET', '/membres/'.$this->memberId);
        self::assertSelectorTextContains('main', '5,0/5');
        self::assertSelectorTextContains('article', '<em>Très ponctuel</em>');
        self::assertSelectorNotExists('article em');
        self::assertSelectorTextNotContains('main', 'member@example.test');
        $this->serviceTrip($this->memberId, $vehicle, ['rabat', 'agadir', 'marrakech'],
            self::local('2026-12-16T08:00'), self::local('2026-12-16T09:00'), self::local('2026-12-16T09:15'), self::local('2026-12-16T10:00'));
        $this->search('rabat', 'agadir', '2026-12-16');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('article', '5,0/5 · 1 avis');
    }

    public function testPassengerCancellationAtIntermediateStopUsesServerRefund(): void
    {
        $booking = $this->db->fetchAssociative("SELECT b.id, b.passenger_id, b.total_price_cents, s.scheduled_departure_at
            FROM booking b JOIN trip_stop s ON s.id = b.boarding_stop_id WHERE b.reference = 'DEMO-003'");
        $this->signIn($booking['passenger_id']);
        $near = new DateTimeImmutable($booking['scheduled_departure_at'], new DateTimeZone('UTC'));
        $this->clock->modify($near->modify('-10 minutes')->format(DATE_ATOM));
        $path = '/passager/reservations/'.$booking['id'];
        $this->browser->request('POST', $path.'/annuler', ['reason' => 'Sans jeton']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', $path);
        self::assertSelectorTextContains('main', '32,50 MAD');
        $data = $this->formValues('Annuler la réservation');
        $data['reason'] = 'Plan changé';
        $this->browser->request('POST', $path.'/annuler', $data + ['refund' => 100_000]);
        self::assertResponseRedirects($path, 303);
        self::assertSame(['status' => 'partially_refunded', 'refunded_amount_cents' => intdiv($booking['total_price_cents'], 2)],
            $this->db->fetchAssociative('SELECT status, refunded_amount_cents FROM payment WHERE booking_id = ?', [$booking['id']]));
        $this->browser->request('GET', '/passager?view=history');
        self::assertSelectorExists('article a[href="'.$path.'"]');
    }

    public function testDriverCancelsOwnPublishedTripAndRefundsThePassenger(): void
    {
        $trip = $this->freeTrip();
        [$a, $b] = $this->stops($trip);
        $booking = self::getContainer()->get(BookingService::class)->reserve($this->memberId, $trip, $a, $b, 1, self::KEY);
        $this->signIn($this->fixtureUser(3));
        $path = '/conducteur/trajets/'.$trip;
        $this->browser->request('POST', $path.'/annuler', ['reason' => 'Sans jeton']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', $path);
        $this->browser->submitForm('Annuler le trajet', ['reason' => 'Changement de programme']);
        self::assertResponseRedirects($path, 303);
        self::assertSame('cancelled', $this->tripStatus($trip));
        self::assertSame(['status' => 'refunded', 'refunded_amount_cents' => 6500], $this->db->fetchAssociative(
            'SELECT status, refunded_amount_cents FROM payment WHERE booking_id = ?', [$booking->getId()],
        ));
        $this->browser->request('GET', '/conducteur?view=history');
        self::assertSelectorExists('article a[href="'.$path.'"]');
    }

    private static function local(string $timestamp): string
    {
        return (new DateTimeImmutable($timestamp, new DateTimeZone('Africa/Casablanca')))->format('Y-m-d\TH:iP');
    }

    private function search(string $from, string $to, string $date, int $seats = 1): void
    {
        $this->browser->request('GET', '/trajets?'.http_build_query([
            'trip_search' => ['origin' => $this->city($from), 'destination' => $this->city($to), 'date' => $date, 'seats' => $seats],
        ]));
    }

    private function signIn(int $id): void
    {
        $this->browser->loginUser(self::getContainer()->get(EntityManagerInterface::class)->find(User::class, $id), 'public_site');
    }

    private function formValues(string $button): array
    {
        return $this->browser->getCrawler()->selectButton($button)->form()->getPhpValues();
    }

    private function city(string $slug): int
    {
        return (int) $this->db->fetchOne('SELECT id FROM city WHERE slug = ?', [$slug]);
    }

    private function fixtureUser(int $number): int
    {
        return (int) $this->db->fetchOne('SELECT id FROM app_user WHERE email = ?', [sprintf('voyageur%02d@example.test', $number)]);
    }

    private function stops(int $id): array
    {
        return $this->db->fetchFirstColumn('SELECT id FROM trip_stop WHERE trip_id = ? ORDER BY position', [$id]);
    }

    private function freeTrip(): int
    {
        return (int) $this->db->fetchOne("SELECT trip_id FROM trip_stop WHERE position = 0 AND city_id = ? AND trip_id IN (SELECT trip_id FROM trip_stop WHERE city_id = ? AND position = 2)", [
            $this->city('marrakech'), $this->city('rabat'),
        ]);
    }

    private function tripStatus(int $id): string
    {
        return $this->db->fetchOne('SELECT status FROM trip WHERE id = ?', [$id]);
    }

    private function serviceTrip(int $driver, int $vehicle, array $slugs, string $departure, string $midArrival, string $midDeparture, string $arrival): int
    {
        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $cities = array_map(fn (string $slug): City => $em->find(City::class, $this->city($slug)), $slugs);
        $trip = $container->get(DraftTripEditor::class)->create($driver, $vehicle, 2, [
            ['city' => $cities[0], 'departure' => $departure],
            ['city' => $cities[1], 'arrival' => $midArrival, 'departure' => $midDeparture, 'price' => 1000],
            ['city' => $cities[2], 'arrival' => $arrival, 'price' => 2250],
        ]);
        $container->get(TripLifecycleService::class)->publish($driver, $trip->getId());

        return $trip->getId();
    }
}
