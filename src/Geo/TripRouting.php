<?php

declare(strict_types=1);

namespace App\Geo;

use App\Domain\Money;
use App\Entity\{Trip, TripSegment};
use App\Enum\TripStatus;
use App\Service\TripTransaction;
use Doctrine\DBAL\{ArrayParameterType, Connection};
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class TripRouting
{
    public function __construct(
        private readonly OsrmRouter $router,
        private readonly RoutePricing $pricing,
        private readonly TripTransaction $transactions,
        private readonly Connection $db,
        #[Autowire(env: 'MAP_TILE_URL')] private readonly string $tileUrl,
    ) {
    }

    /** Read-only page presentation: never requests the provider. */
    public function view(Trip $trip): array
    {
        $markers = [];
        $points = [];
        $stops = $trip->getStops();
        foreach ($stops as $index => $stop) {
            $city = $stop->getCity();
            $point = self::point($city->getLatitude(), $city->getLongitude());
            if ($point !== null) {
                $points[] = $point;
                $markers[] = $point + [
                    'name' => $city->getName(), 'kind' => match ($index) {0 => 'Départ', count($stops) - 1 => 'Arrivée', default => 'Étape'},
                ];
            }
        }
        $route = count($points) === count($stops) && count($points) >= 2 && count($points) <= 25
            ? $this->router->cached($points) : null;
        // The deployment may turn tiles off or switch to an explicitly configured HTTPS provider.
        $tiles = preg_match('~\Ahttps://[a-z0-9.-]+(?::[0-9]+)?/[a-zA-Z0-9/_{}.-]+\z~', $this->tileUrl)
            && str_contains($this->tileUrl, '{z}') && str_contains($this->tileUrl, '{x}') && str_contains($this->tileUrl, '{y}')
            ? $this->tileUrl : '';

        return ['markers' => $markers, 'route' => $route, 'tiles' => $tiles];
    }

    public function inspect(Trip $trip, int $actor, bool $fetch): array
    {
        $this->assertOwner($trip, $actor);
        $snapshot = $this->snapshot($trip);
        $route = $fetch ? $this->router->route($snapshot['points']) : $this->router->cached($snapshot['points']);
        $suggestion = null;
        if ($route !== null) {
            $snapshot['fingerprint'] = $this->consentFingerprint($snapshot['fingerprint'], $route);
            try {
                $suggestion = $this->pricing->suggest($route['legs']);
            } catch (MapFailure) {
                // Road data and manual pricing stay available if the suggestion exceeds the money ceiling.
            }
        }

        return $snapshot + ['route' => $route, 'prices' => $suggestion, 'rate' => $this->pricing->rate];
    }

    public function apply(Trip $trip, int $actor, string $fingerprint, string $mode, array $prices): void
    {
        $this->assertOwner($trip, $actor);
        self::assertDraft($trip);
        $snapshot = $this->snapshot($trip);
        $route = $this->router->cached($snapshot['points']) ?? throw new MapFailure('stale');
        if (!hash_equals($this->consentFingerprint($snapshot['fingerprint'], $route), $fingerprint)) {
            throw new MapFailure('stale');
        }
        $suggestion = match ($mode) {
            'distances' => null,
            'suggested' => $this->pricing->suggest($route['legs'])['segments'],
            'manual' => self::parsePrices($prices, count($route['legs'])),
            default => throw new MapFailure('price_limit'),
        };

        // No HTTP or cache refresh below. Lock City rows in ascending ID order so concurrent
        // geocoding/manual changes cannot invalidate the verified snapshot before commit.
        $this->transactions->run($trip->getId(), function (Trip $fresh) use ($actor, $fingerprint, $route, $suggestion): void {
            $this->assertOwner($fresh, $actor);
            self::assertDraft($fresh);
            $ids = array_map(static fn ($stop) => $stop->getCity()->getId(), $fresh->getStops());
            $coordinates = $this->db->fetchAllAssociativeIndexed(
                'SELECT id, latitude, longitude FROM city WHERE id IN (?) ORDER BY id FOR SHARE',
                [$ids], [ArrayParameterType::INTEGER],
            );
            $current = $this->snapshot($fresh, $coordinates);
            if (!hash_equals($this->consentFingerprint($current['fingerprint'], $route), $fingerprint)) {
                throw new MapFailure('stale');
            }
            foreach ($current['segments'] as $i => $segment) {
                $segment->reviseDraftPricing($suggestion[$i] ?? $segment->getPriceCents(), $route['legs'][$i]);
            }
        });
    }

    private function consentFingerprint(string $itinerary, array $route): string
    {
        return hash('sha256', json_encode([$itinerary, $this->pricing->rate, $route['legs'], $route['distance'], $route['seconds']], JSON_THROW_ON_ERROR));
    }

    private function snapshot(Trip $trip, ?array $coordinates = null): array
    {
        $stops = $trip->getStops();
        if (count($stops) < 2 || count($stops) > 25) {
            throw new MapFailure('missing_coordinates');
        }
        $points = $rows = [];
        foreach ($stops as $i => $stop) {
            $city = $stop->getCity();
            $row = $coordinates === null ? ['latitude' => $city->getLatitude(), 'longitude' => $city->getLongitude()] : ($coordinates[$city->getId()] ?? []);
            $points[] = $point = self::point($row['latitude'] ?? null, $row['longitude'] ?? null) ?? throw new MapFailure('missing_coordinates');
            $rows[] = [$stop->getId(), $city->getId(), $i, $point, $stop->getScheduledArrivalAt()?->format('c'), $stop->getScheduledDepartureAt()?->format('c')];
        }
        $segments = $trip->getSegments();
        usort($segments, static fn (TripSegment $a, TripSegment $b): int => $a->getFromStop()->getPosition() <=> $b->getFromStop()->getPosition());
        if (count($segments) !== count($stops) - 1) {
            throw new MapFailure('stale');
        }
        foreach ($segments as $i => $segment) {
            if ($segment->getFromStop()->getId() !== $stops[$i]->getId() || $segment->getToStop()->getId() !== $stops[$i + 1]->getId()) {
                throw new MapFailure('stale');
            }
        }
        $fingerprint = hash('sha256', json_encode([
            $trip->getId(), $rows,
            array_map(static fn (TripSegment $segment): array => [$segment->getId(), $segment->getPriceCents(), $segment->getDistanceMeters()], $segments),
        ], JSON_THROW_ON_ERROR));

        return ['points' => $points, 'segments' => $segments, 'fingerprint' => $fingerprint];
    }

    private function assertOwner(Trip $trip, int $actor): void
    {
        if ($trip->getDriver()->getId() !== $actor) {
            throw new MapFailure('denied');
        }
    }

    private static function assertDraft(Trip $trip): void
    {
        if ($trip->getStatus() !== TripStatus::DRAFT || $trip->getItineraryLockedAt() !== null) {
            throw new MapFailure('locked');
        }
    }

    private static function point(?string $lat, ?string $lon): ?array
    {
        return $lat === null || $lon === null ? null : ['lat' => Coordinates::decimal($lat, 90), 'lon' => Coordinates::decimal($lon, 180)];
    }

    private static function parsePrices(array $prices, int $count): array
    {
        if (!array_is_list($prices) || count($prices) !== $count) {
            throw new MapFailure('price_limit');
        }
        $total = 0;
        foreach ($prices as &$price) {
            if (!is_string($price) || !preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/', $price) || (int) $price > Money::MAX_CENTS - $total) {
                throw new MapFailure('price_limit');
            }
            $total += $price = (int) $price;
        }

        return $prices;
    }
}
