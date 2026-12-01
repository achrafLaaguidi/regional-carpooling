<?php

declare(strict_types=1);

namespace App\Geo;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};

final class OsrmRouter
{
    public function __construct(
        private readonly ProviderHttp $http,
        private readonly CacheInterface $cache,
        private readonly CacheItemPoolInterface $pool,
        #[Autowire(env: 'OSRM_ENDPOINT')] private readonly string $endpoint,
    ) {
    }

    /** @param list<array{lat: string, lon: string}> $points */
    public function route(array $points): array
    {
        $path = $this->path($points);
        return $this->cache->get($this->key($path), function (ItemInterface $item) use ($path, $points): array {
            $data = $this->http->get('osrm', $this->endpoint, '/route/v1/driving/'.$path, [
                'geometries' => 'geojson', 'overview' => 'simplified', 'alternatives' => 'false', 'steps' => 'false', 'generate_hints' => 'false',
            ]);
            if (in_array($data['code'] ?? null, ['NoRoute', 'NoSegment'], true)) {
                throw new MapFailure('no_route');
            }
            $route = $data['routes'][0] ?? null;
            $legs = $route['legs'] ?? null;
            $line = $route['geometry']['coordinates'] ?? null;
            if (($data['code'] ?? null) !== 'Ok' || !is_array($legs) || !array_is_list($legs) || count($legs) !== count($points) - 1
                || ($route['geometry']['type'] ?? null) !== 'LineString' || !is_array($line) || !array_is_list($line)
                || count($line) < 2 || count($line) > 12000
            ) {
                throw new MapFailure('malformed');
            }
            $distances = [];
            foreach ($legs as $leg) {
                $distances[] = self::positiveInteger($leg['distance'] ?? null);
                self::positiveInteger($leg['duration'] ?? null);
            }
            $distance = self::positiveInteger($route['distance'] ?? null);
            $duration = self::positiveInteger($route['duration'] ?? null);
            if (abs(array_sum($distances) - $distance) > count($distances) + 1) {
                throw new MapFailure('malformed');
            }
            $geometry = [];
            foreach ($line as $point) {
                if (!is_array($point) || !array_is_list($point) || count($point) !== 2) {
                    throw new MapFailure('malformed');
                }
                $geometry[] = [(float) Coordinates::decimal($point[1], 90), (float) Coordinates::decimal($point[0], 180)];
            }
            $item->expiresAfter(86400 * 90);

            return ['distance' => $distance, 'seconds' => $duration, 'legs' => $distances, 'line' => $geometry];
        }, beta: 0);
    }

    public function cached(array $points): ?array
    {
        $record = $this->pool->getItem($this->key($this->path($points)));

        return $record->isHit() ? $record->get() : null;
    }

    private function path(array $points): string
    {
        if (count($points) < 2 || count($points) > 25) {
            throw new MapFailure('missing_coordinates');
        }
        $pairs = [];
        foreach ($points as $point) {
            $pairs[] = Coordinates::decimal($point['lon'], 180).','.Coordinates::decimal($point['lat'], 90);
        }

        return implode(';', $pairs);
    }

    private function key(string $path): string
    {
        return 'osrm_v1_'.hash('sha256', $this->endpoint.'|'.$path);
    }

    private static function positiveInteger(mixed $metric): int
    {
        if ((!is_float($metric) && !is_int($metric)) || !is_finite((float) $metric)
            || $metric < .5 || $metric > 2147483647
        ) {
            throw new MapFailure('malformed');
        }

        return (int) round($metric, 0, PHP_ROUND_HALF_UP);
    }
}
