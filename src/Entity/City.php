<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'city')]
#[ORM\UniqueConstraint(name: 'uniq_city_slug', columns: ['slug'])]
class City
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $name;

    #[ORM\Column(length: 100)]
    private string $slug;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 6, nullable: true)]
    private ?string $latitude;

    #[ORM\Column(type: 'decimal', precision: 9, scale: 6, nullable: true)]
    private ?string $longitude;

    public function __construct(string $name, string $slug, ?string $latitude = null, ?string $longitude = null)
    {
        $name = trim($name);
        $slug = strtolower(trim($slug));
        if ($name === '' || mb_strlen($name) > 100 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 100) {
            throw new \InvalidArgumentException('Invalid city name or slug.');
        }
        $this->slug = $slug;
        $this->reviseDetails($name, $latitude, $longitude);
    }

    public function reviseDetails(string $name, ?string $latitude, ?string $longitude): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('Invalid city name.');
        }
        if (($latitude === null) !== ($longitude === null)) {
            throw new \InvalidArgumentException('Coordinates must be provided together.');
        }
        if ($latitude !== null && $longitude !== null) {
            self::ensureCoordinate($latitude, 90);
            self::ensureCoordinate($longitude, 180);
        }

        $this->name = $name;
        $this->latitude = $latitude;
        $this->longitude = $longitude;
    }

    private static function ensureCoordinate(string $value, int $bound): void
    {
        if (!preg_match('/^-?\d{1,3}(?:\.\d{1,6})?\z/', $value) || abs((float) $value) > $bound) {
            throw new \InvalidArgumentException('Coordinate out of range or excessive precision.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
