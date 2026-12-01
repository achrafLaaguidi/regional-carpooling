<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Geo\{CityGeocoding, NominatimGeocoder, OsrmRouter, RoutePricing, TripRouting};
use App\Service\TripTransaction;
use App\Tests\Functional\Admin\AdminWebTestCase;
use App\Tests\Unit\MapProvidersTest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\{MockHttpClient, Response\MockResponse};

final class MapAccessTest extends AdminWebTestCase
{
    public function testCityGeocodingRequiresAdminAndCsrfAndPersistsOnlyMissingCoordinates(): void
    {
        $id = (int) $this->db->fetchOne("SELECT id FROM city WHERE slug = 'agadir'");
        $this->db->update('city', ['latitude' => null, 'longitude' => null], ['id' => $id]);
        $this->browser->disableReboot();
        $client = new MockHttpClient(MapProvidersTest::response([[
            'name' => 'Agadir', 'category' => 'place', 'address' => ['country_code' => 'ma'],
            'addresstype' => 'city', 'lat' => '30.420516', 'lon' => '-9.583853',
        ]]));
        self::getContainer()->set(CityGeocoding::class, new CityGeocoding(
            new NominatimGeocoder(MapProvidersTest::http($client), new ArrayAdapter(), 'https://nominatim.example.test'), $this->db,
        ));
        $url = '/admin/ville/'.$id.'/geocoder';
        $this->browser->request('GET', $url);
        self::assertResponseRedirects('/admin/login');
        $this->loginAs(false);
        $this->browser->request('POST', $url);
        self::assertResponseStatusCodeSame(403);
        $this->loginAs();
        $this->browser->request('POST', $url);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $client->getRequestsCount());
        $this->browser->request('GET', $url);
        $this->browser->submitForm('Résoudre les coordonnées');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=status]', 'Coordonnées enregistrées');
        self::assertSame(['latitude' => '30.420516', 'longitude' => '-9.583853'], $this->db->fetchAssociative('SELECT latitude, longitude FROM city WHERE id = ?', [$id]));
        self::assertSame(1, $client->getRequestsCount());
    }

    public function testOwnerPreviewIsExplicitAndProviderOutageDoesNotHideTheTextItinerary(): void
    {
        $row = $this->db->fetchAssociative("SELECT t.id, t.driver_id FROM trip t WHERE t.status = 'draft'");
        $trip = $row['id'];
        $driver = $row['driver_id'];
        $this->browser->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 503]));
        $cache = new ArrayAdapter();
        self::getContainer()->set(TripRouting::class, new TripRouting(
            new OsrmRouter(MapProvidersTest::http($client), $cache, $cache, 'https://routing.example.test'),
            new RoutePricing(50), new TripTransaction($em), $em->getConnection(), '',
        ));
        $url = '/conducteur/trajets/'.$trip.'/itineraire';
        $this->browser->request('GET', $url);
        self::assertResponseRedirects('/connexion');
        $this->browser->loginUser($em->find(User::class, $this->adminId), 'public_site');
        $this->browser->request('POST', $url.'/appliquer');
        self::assertResponseStatusCodeSame(404);
        $this->browser->loginUser($em->find(User::class, $driver), 'public_site');
        $this->browser->request('POST', $url);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('POST', $url.'/appliquer');
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $client->getRequestsCount());
        $this->browser->submitForm('Calculer l’itinéraire routier');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role=alert]', 'Le service routier est indisponible');
        self::assertSelectorTextContains('ol', 'Casablanca');
        self::assertSelectorNotExists('form[action$="/appliquer"]');
        self::assertSame(1, $client->getRequestsCount());
    }
}
