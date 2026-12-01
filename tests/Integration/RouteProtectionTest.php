<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\{City, Trip};
use App\Geo\{CityGeocoding, MapFailure, MySqlProviderGate, NominatimGeocoder, OsrmRouter, RoutePricing, TripRouting};
use App\Service\TripTransaction;
use App\Tests\Unit\MapProvidersTest;
use LogicException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\{MockHttpClient, Response\MockResponse};

final class RouteProtectionTest extends CommittedBusinessTestCase
{
    public function testGlobalCooldownAndProviderBackoffAcrossConnections(): void
    {
        $connection = $this->em->getConnection();
        $one = new MySqlProviderGate($connection);
        $two = new MySqlProviderGate($this->observer);
        $previous = $this->observer->fetchOne("SELECT next_request_us FROM map_provider_quota WHERE provider = 'nominatim'");
        $reset = fn () => $this->observer->executeStatement("UPDATE map_provider_quota SET next_request_us = 0 WHERE provider = 'nominatim'");
        try {
            $reset();
            self::assertSame(['ok'], $one->run('nominatim', function () use ($connection, $two): array {
                self::assertFalse($connection->isTransactionActive());
                $this->rejectsMap('rate_limit', fn () => $two->run('nominatim', static fn () => self::fail('Another worker must not send.')));
                return ['ok'];
            }));
            $this->rejectsMap('rate_limit', fn () => $two->run('nominatim', static fn () => self::fail('Cooldown must be shared.')));
            $reset();
            $this->rejectsMap('rate_limit', fn () => $one->run('nominatim', static fn () => throw new MapFailure('rate_limit', 35)));
            self::assertGreaterThan(33_000_000, (int) $this->observer->fetchOne(
                "SELECT next_request_us - UNIX_TIMESTAMP(NOW(6)) * 1000000 FROM map_provider_quota WHERE provider = 'nominatim'",
            ));
            $connection->beginTransaction();
            try {
                $one->run('nominatim', static fn () => self::fail('Provider requests inside SQL transactions are forbidden.'));
                self::fail('Transaction guard was bypassed.');
            } catch (LogicException) {
                self::assertTrue($connection->isTransactionActive());
            } finally {
                $connection->rollBack();
            }
        } finally {
            $this->observer->update('map_provider_quota', ['next_request_us' => $previous], ['provider' => 'nominatim']);
        }
    }

    public function testGeocodingNeverOverwritesCoordinatesAddedDuringLookup(): void
    {
        $f = $this->fixture();
        $city = $this->em->find(City::class, $f['cities'][0]);
        $client = new MockHttpClient(function () use ($city): MockResponse {
            self::assertFalse($this->em->getConnection()->isTransactionActive());
            $this->observer->update('city', ['latitude' => '30.200000', 'longitude' => '-9.300000'], ['id' => $city->getId()]);
            return MapProvidersTest::response([[
                'name' => 'Agadir', 'category' => 'place', 'address' => ['country_code' => 'ma'],
                'addresstype' => 'city', 'lat' => '30.42051', 'lon' => '-9.583853',
            ]]);
        });
        $service = new CityGeocoding(
            new NominatimGeocoder(MapProvidersTest::http($client), new ArrayAdapter(), 'https://nominatim.example.test'),
            $this->em->getConnection(),
        );
        self::assertFalse($service->fillMissing($city));
        self::assertSame(['latitude' => '30.200000', 'longitude' => '-9.300000'], $this->observer->fetchAssociative(
            'SELECT latitude, longitude FROM city WHERE id = ?', [$city->getId()],
        ));
        $this->em->refresh($city);
        self::assertFalse($service->fillMissing($city));
        self::assertSame(1, $client->getRequestsCount());
    }

    public function testOnlyExplicitDraftOwnerCanStoreDistancesOrPrices(): void
    {
        $f = $this->fixture(publish: false);
        $trip = $this->withCoordinates($f);
        $client = new MockHttpClient(function (): MockResponse {
            self::assertFalse($this->em->getConnection()->isTransactionActive());
            return MapProvidersTest::response(MapProvidersTest::route());
        });
        $routing = $this->service($client);
        self::assertNull($routing->view($trip)['route']);
        $this->rejectsMap('denied', fn () => $routing->inspect($trip, $f['riders'][2], true));
        self::assertSame(0, $client->getRequestsCount());
        $preview = $routing->inspect($trip, $f['driver'], true);
        self::assertSame([60, 115], $preview['prices']['segments']);
        self::assertSame([[null, 7500], [null, 6000]], $this->segments($f['trip']));
        $this->rejectsMap('denied', fn () => $routing->apply($trip, $f['riders'][2], $preview['fingerprint'], 'suggested', []));
        $routing->apply($trip, $f['driver'], $preview['fingerprint'], 'distances', []);
        self::assertSame([[1200, 7500], [2301, 6000]], $this->segments($f['trip']));
        $trip = $this->em->find(Trip::class, $f['trip']);
        $preview = $routing->inspect($trip, $f['driver'], false);
        $routing->apply($trip, $f['driver'], $preview['fingerprint'], 'manual', ['80', '120']);
        self::assertSame([[1200, 80], [2301, 120]], $this->segments($f['trip']));
        $trip = $this->em->find(Trip::class, $f['trip']);
        $preview = $routing->inspect($trip, $f['driver'], false);
        $routing->apply($trip, $f['driver'], $preview['fingerprint'], 'suggested', []);
        self::assertSame([[1200, 60], [2301, 115]], $this->segments($f['trip']));
        self::assertSame(1, $client->getRequestsCount());

        $this->lifecycle()->publish($f['driver'], $f['trip']);
        $trip = $this->em->find(Trip::class, $f['trip']);
        $this->rejectsMap('locked', fn () => $routing->apply($trip, $f['driver'], $preview['fingerprint'], 'suggested', []));
        $booking = $this->booking()->reserve($f['riders'][0], $f['trip'], $f['stops'][0], $f['stops'][2], 1);
        $trip = $this->em->find(Trip::class, $f['trip']);
        self::assertNotNull($trip->getItineraryLockedAt());
        $this->rejectsMap('locked', fn () => $routing->apply($trip, $f['driver'], $preview['fingerprint'], 'manual', ['0', '0']));
        self::assertSame(175, $booking->getTotalPriceCents());
        self::assertSame([[1200, 60], [2301, 115]], $this->segments($f['trip']));
    }

    public function testCoordinateChangeDuringExternalPreviewIsRejectedUnderTripLock(): void
    {
        $f = $this->fixture(publish: false);
        $trip = $this->withCoordinates($f);
        $client = new MockHttpClient(function () use ($f): MockResponse {
            self::assertFalse($this->em->getConnection()->isTransactionActive());
            $this->observer->update('city', ['latitude' => '31.500000'], ['id' => $f['cities'][1]]);
            return MapProvidersTest::response(MapProvidersTest::route());
        });
        $routing = $this->service($client);
        $preview = $routing->inspect($trip, $f['driver'], true);
        $this->rejectsMap('stale', fn () => $routing->apply($trip, $f['driver'], $preview['fingerprint'], 'suggested', []));
        self::assertSame([[null, 7500], [null, 6000]], $this->segments($f['trip']));
        self::assertFalse($this->em->getConnection()->isTransactionActive());
        self::assertSame(1, $client->getRequestsCount());
    }

    public function testChangedPricingRateRequiresAnotherExplicitPreview(): void
    {
        $f = $this->fixture(publish: false);
        $trip = $this->withCoordinates($f);
        $client = new MockHttpClient(MapProvidersTest::response(MapProvidersTest::route()));
        $cache = new ArrayAdapter();
        $preview = $this->service($client, $cache, 50)->inspect($trip, $f['driver'], true);
        $this->rejectsMap('stale', fn () => $this->service($client, $cache, 75)->apply(
            $trip, $f['driver'], $preview['fingerprint'], 'suggested', [],
        ));
        self::assertSame([[null, 7500], [null, 6000]], $this->segments($f['trip']));
        self::assertSame(1, $client->getRequestsCount());
    }

    public function testProviderFailureLeavesManualRouteAndBookingAvailable(): void
    {
        $f = $this->fixture();
        $trip = $this->em->find(Trip::class, $f['trip']);
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 503]));
        $routing = $this->service($client);
        $this->rejectsMap('missing_coordinates', fn () => $routing->inspect($trip, $f['driver'], true));
        self::assertSame(0, $client->getRequestsCount());
        $trip = $this->withCoordinates($f);
        $this->rejectsMap('unavailable', fn () => $routing->inspect($trip, $f['driver'], true));
        self::assertNull($routing->view($trip)['route']);
        self::assertCount(3, $routing->view($trip)['markers']);
        self::assertSame([[null, 7500], [null, 6000]], $this->segments($f['trip']));
        $booking = $this->booking()->reserve($f['riders'][0], $f['trip'], $f['stops'][0], $f['stops'][2], 1);
        self::assertSame(13500, $booking->getTotalPriceCents());
        self::assertSame(1, $client->getRequestsCount());
    }

    private function withCoordinates(array $f): Trip
    {
        foreach (MapProvidersTest::points() as $index => $point) {
            $this->observer->update('city', ['latitude' => $point['lat'], 'longitude' => $point['lon']], ['id' => $f['cities'][$index]]);
        }
        $this->em->clear();

        return $this->em->find(Trip::class, $f['trip']);
    }

    private function service(MockHttpClient $client, ?ArrayAdapter $cache = null, int $rate = 50): TripRouting
    {
        $cache ??= new ArrayAdapter();
        return new TripRouting(
            new OsrmRouter(MapProvidersTest::http($client), $cache, $cache, 'https://routing.example.test'),
            new RoutePricing($rate), new TripTransaction($this->em), $this->em->getConnection(), '',
        );
    }

    private function segments(int $trip): array
    {
        return $this->observer->fetchAllNumeric(
            'SELECT s.distance_meters, s.price_cents FROM trip_segment s JOIN trip_stop f ON f.id = s.from_stop_id
             WHERE s.trip_id = ? ORDER BY f.position',
            [$trip],
        );
    }

    private function rejectsMap(string $reason, callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected map failure: '.$reason);
        } catch (MapFailure $failure) {
            self::assertSame($reason, $failure->reason);
        }
    }
}
