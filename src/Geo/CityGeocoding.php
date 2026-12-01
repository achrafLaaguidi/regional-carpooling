<?php

declare(strict_types=1);

namespace App\Geo;

use App\Entity\City;
use Doctrine\DBAL\Connection;

final class CityGeocoding
{
    public function __construct(private readonly NominatimGeocoder $geocoder, private readonly Connection $db)
    {
    }

    public function fillMissing(City $city): bool
    {
        if ($city->getLatitude() !== null) {
            return false;
        }
        $point = $this->geocoder->resolve($city);

        return $this->db->executeStatement(
            'UPDATE city SET latitude = ?, longitude = ? WHERE id = ? AND BINARY name = BINARY ?
             AND latitude IS NULL AND longitude IS NULL',
            [$point['lat'], $point['lon'], $city->getId(), $city->getName()],
        ) === 1;
    }
}
