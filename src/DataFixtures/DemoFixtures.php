<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Service\DemoDataset;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;

final class DemoFixtures extends Fixture
{
    public function __construct(private readonly DemoDataset $dataset)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $this->loadAt($manager, new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')));
    }

    public function loadAt(ObjectManager $manager, DateTimeImmutable $reference): void
    {
        if (!$manager instanceof EntityManagerInterface) {
            throw new \LogicException('Doctrine ORM is required for the demonstration dataset.');
        }
        $this->dataset->loadAt($manager, $reference);
    }
}
