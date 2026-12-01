<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AccountRegistrar;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

abstract class CreateAccountCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AccountRegistrar $registrar,
    ) {
        parent::__construct();
    }

    abstract protected function isAdministrator(): bool;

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

        $firstName = (string) $io->ask('Prénom');
        $lastName = (string) $io->ask('Nom');

        $password = $io->askQuestion((new Question('Mot de passe (au moins 15 caractères, maximum 72 octets)'))->setHidden(true)->setHiddenFallback(false));
        $confirm = $io->askQuestion((new Question('Confirmez le mot de passe'))->setHidden(true)->setHiddenFallback(false));
        if (!is_string($password) || mb_strlen($password, 'UTF-8') < 15 || strlen($password) > 72 || str_contains($password, "\0")
            || !is_string($confirm) || !hash_equals($password, $confirm)
        ) {
            $io->error('Mot de passe trop court, trop long ou confirmation différente.');

            return Command::INVALID;
        }

        try {
            if ($this->isAdministrator()) {
                $this->registrar->provisionAdministrator($firstName, $lastName, $email, $password);
            } else {
                $this->registrar->register($firstName, $lastName, $email, $password);
            }
        } catch (\InvalidArgumentException) {
            $io->error('Adresse e-mail, prénom ou nom invalide.');

            return Command::INVALID;
        } catch (UniqueConstraintViolationException) {
            $io->error('Cette adresse est déjà utilisée. Aucun compte n’a été modifié.');

            return Command::FAILURE;
        }

        $io->success($this->isAdministrator() ? 'Compte administrateur créé.' : 'Compte membre créé.');

        return Command::SUCCESS;
    }
}
