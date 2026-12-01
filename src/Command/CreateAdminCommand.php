<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:admin:create', description: 'Créer un compte administrateur sans transmettre son mot de passe en argument.')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du nouveau compte');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = User::normalizeEmail((string) $input->getArgument('email'));
        if (!$input->isInteractive() || strlen($email) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Utilisez une adresse valide et un terminal interactif.');

            return Command::INVALID;
        }
        if ($this->users->loadUserByIdentifier($email) !== null) {
            $io->error('Cette adresse est déjà utilisée. Aucun compte n’a été modifié.');

            return Command::FAILURE;
        }

        $now = new DateTimeImmutable();
        try {
            $user = new User((string) $io->ask('Prénom'), (string) $io->ask('Nom'), $email, $now, ['ROLE_ADMIN']);
        } catch (\InvalidArgumentException) {
            $io->error('Prénom ou nom invalide.');

            return Command::INVALID;
        }

        $password = $io->askQuestion((new Question('Mot de passe (15 à 72 octets)'))->setHidden(true)->setHiddenFallback(false));
        $confirm = $io->askQuestion((new Question('Confirmez le mot de passe'))->setHidden(true)->setHiddenFallback(false));
        if (!is_string($password) || strlen($password) < 15 || strlen($password) > 72 || str_contains($password, "\0")
            || !is_string($confirm) || !hash_equals($password, $confirm)
        ) {
            $io->error('Mot de passe trop court, trop long ou confirmation différente.');

            return Command::INVALID;
        }

        $user->setPasswordHash($this->hasher->hashPassword($user, $password), $now);
        unset($password, $confirm);
        try {
            $this->em->persist($user);
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            $io->error('Cette adresse est déjà utilisée. Aucun compte n’a été modifié.');

            return Command::FAILURE;
        }

        $io->success('Compte administrateur créé.');

        return Command::SUCCESS;
    }
}
