<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Time;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $firstName;

    #[ORM\Column(length: 80)]
    private string $lastName;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 255)]
    private ?string $password = null;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    /** @param list<string> $roles */
    public function __construct(
        string $firstName,
        string $lastName,
        string $email,
        DateTimeImmutable $createdAt,
        array $roles = [],
    ) {
        $email = self::normalizeEmail($email);
        if (strlen($email) > 180 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Invalid account email.');
        }
        foreach ($roles as $role) {
            if (!in_array($role, ['ROLE_USER', 'ROLE_ADMIN'], true)) {
                throw new \InvalidArgumentException('Unknown account role.');
            }
        }

        $this->email = $email;
        $this->roles = array_values(array_unique($roles));
        $this->createdAt = $this->updatedAt = Time::utc($createdAt);
        $this->rename($firstName, $lastName, $createdAt);
    }

    public function rename(string $firstName, string $lastName, DateTimeImmutable $at): void
    {
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if ($firstName === '' || $lastName === '' || mb_strlen($firstName) > 80 || mb_strlen($lastName) > 80) {
            throw new \InvalidArgumentException('Invalid account name.');
        }
        $at = Time::utc($at);
        if ($at < $this->updatedAt) {
            throw new \InvalidArgumentException('Profile timestamp is before the last update.');
        }
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->updatedAt = $at;
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPasswordHash(string $hash, DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        if (strlen($hash) > 255 || password_get_info($hash)['algo'] === null || $at < $this->updatedAt) {
            throw new \InvalidArgumentException('Invalid password hash or change timestamp.');
        }
        $this->password = $hash;
        $this->updatedAt = $at;
    }

    /** Keep Symfony's password-change check without storing the full hash in the session. */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = $this->password === null ? null : hash('crc32c', $this->password);

        return $data;
    }

    public function eraseCredentials(): void
    {
        // The account does not store transient plaintext credentials.
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function __toString(): string
    {
        return $this->firstName.' '.$this->lastName;
    }
}
