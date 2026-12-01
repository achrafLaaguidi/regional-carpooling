<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\{Trip, User, Vehicle};
use App\Enum\BusinessError;
use App\Exception\BusinessRuleViolation;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final class DriverGarage
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ClockInterface $clock)
    {
    }

    public function list(int $owner): array
    {
        return $this->em->getRepository(Vehicle::class)->findBy(['owner' => $owner], ['id' => 'DESC']);
    }

    public function owned(int $owner, int $id): Vehicle
    {
        return $this->em->getRepository(Vehicle::class)->findOneBy(['id' => $id, 'owner' => $owner])
            ?? throw new BusinessRuleViolation(BusinessError::NOT_FOUND);
    }

    public function save(int $owner, ?int $id, array $data): Vehicle
    {
        if ($id === null) {
            $user = $this->em->find(User::class, $owner) ?? throw new BusinessRuleViolation(BusinessError::ACCESS_DENIED);
            $vehicle = new Vehicle($user, $data['brand'], $data['model'], $data['color'], $data['registration'], $data['capacity'], $this->clock->now());
            $this->em->persist($vehicle);
        } else {
            $vehicle = $this->owned($owner, $id);
            $vehicle->describe($data['brand'], $data['model'], $data['color']);
        }
        $this->em->flush();

        return $vehicle;
    }

    public function remove(int $owner, int $id): void
    {
        $vehicle = $this->owned($owner, $id);
        if ($this->em->getRepository(Trip::class)->count(['vehicle' => $vehicle]) > 0) {
            throw new \DomainException('A referenced vehicle cannot be removed.');
        }
        $this->em->remove($vehicle);
        $this->em->flush(); // The restrictive FK also covers a concurrent new draft.
    }
}
