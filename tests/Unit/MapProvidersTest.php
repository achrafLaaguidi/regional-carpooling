<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\City;
use App\Geo\{MapFailure, NominatimGeocoder, OsrmRouter, ProviderGate, ProviderHttp, RoutePricing};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\{MockHttpClient, Response\MockResponse};

final class MapProvidersTest extends TestCase
{
    private const NOMINATIM = 'https://nominatim.example.test';
    private const OSRM = 'https://routing.example.test';

    public function testGeocodingReusesCoordinatesAndCachesOnlyMoroccanMatch(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('GET', $method);
            self::assertStringStartsWith(self::NOMINATIM.'/search?', $url);
            self::assertStringContainsString('countrycodes=ma', $url);
            self::assertStringContainsString('city=Agadir', $url);
            self::assertSame(0, $options['max_redirects']);
            self::assertSame(5.0, (float) $options['max_duration']);
            self::assertContains('User-Agent: Carpool-Test/1.0', $options['normalized_headers']['user-agent']);
            return self::response([self::place('es'), self::place('ma')]);
        });
        $service = new NominatimGeocoder(self::http($client), new ArrayAdapter(), self::NOMINATIM);
        self::assertSame(['lat' => '32.000000', 'lon' => '-9.000000'], $service->resolve(new City('Safi', 'safi', '32.000000', '-9.000000')));
        self::assertSame(0, $client->getRequestsCount());
        $city = new City('Agadir', 'agadir');
        self::assertSame(['lat' => '30.420517', 'lon' => '-9.583853'], $service->resolve($city));
        self::assertSame(['lat' => '30.420517', 'lon' => '-9.583853'], $service->resolve($city));
        self::assertSame(1, $client->getRequestsCount());
    }

    #[DataProvider('geocodingFailures')]
    public function testFailedGeocodingIsNotCached(mixed $body, string $reason): void
    {
        $client = new MockHttpClient([self::response($body), self::response([self::place('ma')])]);
        $service = new NominatimGeocoder(self::http($client), new ArrayAdapter(), self::NOMINATIM);
        $city = new City('Agadir', 'agadir');
        try {
            $service->resolve($city);
            self::fail('Expected geocoding failure.');
        } catch (MapFailure $failure) {
            self::assertSame($reason, $failure->reason);
        }
        self::assertSame('30.420517', $service->resolve($city)['lat']);
        self::assertSame(2, $client->getRequestsCount());
    }

    public static function geocodingFailures(): iterable
    {
        yield 'not found' => [[], 'not_found'];
        yield 'wrong country' => [[self::place('es')], 'not_found'];
        yield 'ambiguous' => [[self::place('ma'), self::place('ma', '31')], 'ambiguous'];
        yield 'invalid coordinate' => [[self::place('ma', '999')], 'malformed'];
        yield 'invalid shape' => [['an object' => []], 'malformed'];
    }

    public function testOsrmUsesOrderedLongitudeLatitudeAndCachesLegsAndGeoJson(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            self::assertStringContainsString('/route/v1/driving/-9.000000,30.000000;-8.000000,31.000000;-7.000000,32.000000?', $url);
            self::assertStringContainsString('geometries=geojson', $url);

            return self::response(self::route());
        });
        $cache = new ArrayAdapter();
        $router = new OsrmRouter(self::http($client), $cache, $cache, self::OSRM);
        self::assertNull($router->cached(self::points()));
        $route = $router->route(self::points());
        self::assertSame(['distance' => 3501, 'seconds' => 280, 'legs' => [1200, 2301],
            'line' => [[30.0, -9.0], [31.0, -8.0], [32.0, -7.0]]], $route);
        self::assertSame($route, $router->route(self::points()));
        self::assertSame($route, $router->cached(self::points()));
        self::assertNull($router->cached(array_reverse(self::points())));
        self::assertSame(1, $client->getRequestsCount());
    }

    #[DataProvider('routeFailures')]
    public function testRouteRejectsMissingOrMalformedProviderData(string $case, string $reason): void
    {
        $body = self::route();
        if ($case === 'legs') {
            array_pop($body['routes'][0]['legs']);
        } elseif ($case === 'distance') {
            $body['routes'][0]['legs'][0]['distance'] = 0;
        } elseif ($case === 'geometry') {
            $body['routes'][0]['geometry']['coordinates'][0] = [16, 91];
        } elseif ($case === 'no_route') {
            $body = ['code' => 'NoRoute'];
        }
        $cache = new ArrayAdapter();
        $client = new MockHttpClient(self::response($body, $case === 'no_route' ? 400 : 200));
        $router = new OsrmRouter(self::http($client), $cache, $cache, self::OSRM);
        try {
            $router->route($case === 'missing' ? [] : self::points());
            self::fail('Invalid route was accepted.');
        } catch (MapFailure $failure) {
            self::assertSame($reason, $failure->reason);
        }
        self::assertSame($case === 'missing' ? 0 : 1, $client->getRequestsCount());
        self::assertNull($router->cached(self::points()));
    }

    public static function routeFailures(): iterable
    {
        yield ['missing', 'missing_coordinates'];
        yield ['legs', 'malformed'];
        yield ['distance', 'malformed'];
        yield ['geometry', 'malformed'];
        yield ['no_route', 'no_route'];
    }

    public function testProviderRateLimitTimeoutAndEndpointGuards(): void
    {
        $client = new MockHttpClient([
            new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after: 35']]),
            new MockResponse((static function (): iterable { yield ''; })()),
            new MockResponse('broken'),
            new MockResponse('', ['http_code' => 302, 'response_headers' => ['location: http://localhost/']]),
        ]);
        $http = self::http($client);
        foreach (['http://routing.example.test', 'https://localhost', 'https://routing.example.test@private.test', 'https://routing.example.test/../escape'] as $endpoint) {
            try {
                $http->get('osrm', $endpoint, '/test', []);
                self::fail('Untrusted endpoint was accepted.');
            } catch (MapFailure $failure) {
                self::assertSame('configuration', $failure->reason);
            }
        }
        self::assertSame(0, $client->getRequestsCount());
        foreach ([['rate_limit', 35], ['unavailable', 0], ['malformed', 0], ['unavailable', 0]] as [$reason, $retry]) {
            try {
                $http->get('osrm', self::OSRM, '/test', []);
                self::fail('Provider failure was accepted.');
            } catch (MapFailure $failure) {
                self::assertSame([$reason, $retry], [$failure->reason, $failure->retryAfter]);
            }
        }
        self::assertSame(4, $client->getRequestsCount());
    }

    public function testPricingUsesIntegerHalfUpAndChecksTotalOverflow(): void
    {
        self::assertSame(['segments' => [0, 1, 50, 51], 'total' => 102], (new RoutePricing(50))->suggest([9, 10, 1000, 1010]));
        self::assertSame(['segments' => [0], 'total' => 0], (new RoutePricing(0))->suggest([2147483647]));
        $this->expectExceptionMessage('price_limit');
        (new RoutePricing(1000000))->suggest([60000, 60000]);
    }

    public static function http(MockHttpClient $client, ?ProviderGate $gate = null): ProviderHttp
    {
        return new ProviderHttp($client, $gate ?? new class implements ProviderGate {
            public function run(string $provider, callable $request): array
            {
                return $request();
            }
        }, 'nominatim.example.test,routing.example.test', 'Carpool-Test/1.0', 5);
    }

    public static function route(): array
    {
        return ['code' => 'Ok', 'routes' => [[
            'distance' => 3501.2, 'duration' => 279.7,
            'legs' => [['distance' => 1200.4, 'duration' => 110], ['distance' => 2300.8, 'duration' => 169.7]],
            'geometry' => ['type' => 'LineString', 'coordinates' => [[-9, 30], [-8, 31], [-7, 32]]],
        ]]];
    }

    public static function points(): array
    {
        return [['lat' => '30', 'lon' => '-9'], ['lat' => '31', 'lon' => '-8'], ['lat' => '32', 'lon' => '-7']];
    }

    public static function response(mixed $value, int $code = 200): MockResponse
    {
        return new MockResponse(json_encode($value, JSON_THROW_ON_ERROR), ['http_code' => $code]);
    }

    private static function place(string $country, string $latitude = '30.4205169'): array
    {
        return ['name' => 'أكادير', 'namedetails' => ['name:fr' => 'Agadir'], 'category' => 'place',
            'address' => ['country_code' => $country], 'addresstype' => 'city', 'lat' => $latitude, 'lon' => '-9.583853'];
    }
}
