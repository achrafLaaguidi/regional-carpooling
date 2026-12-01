<?php

declare(strict_types=1);

namespace App\Geo;

use App\Entity\City;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};

final class NominatimGeocoder
{
    public function __construct(
        private readonly ProviderHttp $http,
        private readonly CacheInterface $cache,
        #[Autowire(env: 'NOMINATIM_ENDPOINT')] private readonly string $endpoint,
    ) {
    }

    /** @return array{lat: string, lon: string} */
    public function resolve(City $city): array
    {
        if ($city->getLatitude() !== null && $city->getLongitude() !== null) {
            return ['lat' => $city->getLatitude(), 'lon' => $city->getLongitude()];
        }
        $name = $city->getName();
        $key = 'nominatim_v1_'.hash('sha256', $this->endpoint.'|'.mb_strtolower($name));
        return $this->cache->get($key, function (ItemInterface $item) use ($name): array {
            $rows = $this->http->get('nominatim', $this->endpoint, '/search', [
                'city' => $name, 'countrycodes' => 'ma', 'format' => 'jsonv2', 'addressdetails' => 1, 'namedetails' => 1, 'limit' => 8,
            ]);
            if (!array_is_list($rows)) {
                throw new MapFailure('malformed');
            }
            $slugger = new AsciiSlugger('fr');
            $normalize = static fn (string $value): string => $slugger->slug($value)->lower()->toString();
            $target = $normalize($name);
            $matches = [];
            foreach ($rows as $row) {
                if (!is_array($row) || !is_array($row['address'] ?? null) || !is_string($row['name'] ?? null)) {
                    throw new MapFailure('malformed');
                }
                $category = $row['category'] ?? $row['class'] ?? '';
                if (($row['address']['country_code'] ?? '') !== 'ma' || !in_array($category, ['place', 'boundary'], true)
                    || !in_array($row['addresstype'] ?? '', ['city', 'town', 'village', 'municipality'], true)
                ) {
                    continue;
                }
                $details = is_array($row['namedetails'] ?? null) ? $row['namedetails'] : [];
                $names = [$row['name'], $details['name:fr'] ?? '', $details['name:en'] ?? '', $details['name:ar'] ?? ''];
                if (!in_array($target, array_map($normalize, array_filter($names, 'is_string')), true)) {
                    continue;
                }
                $lat = Coordinates::decimal($row['lat'] ?? null, 90);
                $lon = Coordinates::decimal($row['lon'] ?? null, 180);
                $matches[$category === 'place' ? 0 : 1][$lat.','.$lon] = ['lat' => $lat, 'lon' => $lon];
            }
            $best = $matches[0] ?? $matches[1] ?? [];
            if (count($best) !== 1) {
                throw new MapFailure($best === [] ? 'not_found' : 'ambiguous');
            }
            $item->expiresAfter(86400 * 90);

            return array_values($best)[0];
        });
    }
}
