<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccountRegistrar
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function register(string $firstName, string $lastName, string $email, #[\SensitiveParameter] string $password): void
    {
        $this->create($firstName, $lastName, $email, $password, ['ROLE_USER']);
    }

    public function provisionAdministrator(string $firstName, string $lastName, string $email, #[\SensitiveParameter] string $password): void
    {
        $this->create($firstName, $lastName, $email, $password, ['ROLE_ADMIN']);
    }

    private function create(
        string $firstName,
        string $lastName,
        string $email,
        #[\SensitiveParameter] string $password,
        array $roles,
    ): void {
        $now = $this->clock->now();
        $user = new User($firstName, $lastName, $email, $now, $roles);
        $user->setPasswordHash($this->hasher->hashPassword($user, $password), $now);
        $this->em->persist($user);
        $this->em->flush(); // MySQL's unique email index arbitrates concurrent sign-ups.
    }
}
