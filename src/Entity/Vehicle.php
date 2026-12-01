<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Time;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'vehicle')]
#[ORM\UniqueConstraint(name: 'uniq_vehicle_registration', columns: ['registration_number'])]
class Vehicle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $owner;

    #[ORM\Column(length: 80)]
    private string $brand;

    #[ORM\Column(length: 80)]
    private string $model;

    #[ORM\Column(length: 40)]
    private string $color;

    #[ORM\Column(length: 24)]
    private string $registrationNumber;

    #[ORM\Column]
    private int $passengerCapacity;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(
        User $owner,
        string $brand,
        string $model,
        string $color,
        string $registrationNumber,
        int $passengerCapacity,
        DateTimeImmutable $createdAt,
    ) {
        $registrationNumber = strtoupper(preg_replace('/[\s-]+/', '', $registrationNumber) ?? '');
        if (!preg_match('/^[A-Z0-9]{1,24}\z/', $registrationNumber)
            || $passengerCapacity < 1 || $passengerCapacity > 2_147_483_647
        ) {
            throw new \InvalidArgumentException('Invalid vehicle details or capacity.');
        }
        $this->owner = $owner;
        $this->describe($brand, $model, $color);
        $this->registrationNumber = $registrationNumber;
        $this->passengerCapacity = $passengerCapacity;
        $this->createdAt = Time::utc($createdAt);
    }

    public function describe(string $brand, string $model, string $color): void
    {
        $brand = trim($brand);
        $model = trim($model);
        $color = trim($color);
        if ($brand === '' || $model === '' || $color === '' || mb_strlen($brand) > 80
            || mb_strlen($model) > 80 || mb_strlen($color) > 40
        ) {
            throw new \InvalidArgumentException('Invalid vehicle details.');
        }
        $this->brand = $brand;
        $this->model = $model;
        $this->color = $color;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function getRegistrationNumber(): string
    {
        return $this->registrationNumber;
    }

    public function getPassengerCapacity(): int
    {
        return $this->passengerCapacity;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function __toString(): string
    {
        return $this->brand.' '.$this->model.' #'.$this->id;
    }
}
