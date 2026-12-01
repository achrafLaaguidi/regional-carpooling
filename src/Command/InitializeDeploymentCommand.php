<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Service\{AccountRegistrar, DemoDataset};
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{ArrayInput, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:deploy:initialize', description: 'Appliquer les migrations et, sur demande, initialiser une base Docker de démonstration vide.')]
final class InitializeDeploymentCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DemoDataset $dataset,
        private readonly AccountRegistrar $accounts,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'bool:DEPLOY_DEMO')] private readonly bool $demo,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
        #[Autowire('%kernel.debug%')] private readonly bool $debug,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $db = $this->em->getConnection();
        $database = $this->demo ? 'regional_carpooling_demo' : 'regional_carpooling_deploy';
        $lock = $database.':initialize';
        $locked = false;
        try {
            if ($this->environment !== 'prod' || $this->debug || $db->isTransactionActive() || $db->fetchNumeric(
                "SELECT DATABASE(), SUBSTRING_INDEX(CURRENT_USER(), '@', 1)",
            ) !== [$database, $database.'_app']) {
                $io->error('Initialisation réservée au compte et au schéma Compose dédiés, sans debug.');

                return Command::FAILURE;
            }
            if ((int) $db->fetchOne('SELECT GET_LOCK(?, 30)', [$lock]) !== 1) {
                $io->error('Impossible d’obtenir le verrou d’initialisation.');

                return Command::FAILURE;
            }
            $locked = true;
            $migration = $this->getApplication()?->find('doctrine:migrations:migrate');
            $arguments = new ArrayInput(['--no-interaction' => true, '--allow-no-migration' => true]);
            $arguments->setInteractive(false);
            if ($migration === null || $migration->run($arguments, $output) !== Command::SUCCESS) {
                $io->error('Les migrations Doctrine ont échoué. Voir la sortie du service init.');

                return Command::FAILURE;
            }
            if ((int) $db->fetchOne('SELECT IS_USED_LOCK(?) = CONNECTION_ID()', [$lock]) !== 1) {
                $io->error('Le verrou d’initialisation a été perdu. Aucune fixture ne sera chargée.');

                return Command::FAILURE;
            }

            if ($this->demo) {
                $db->executeStatement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $loaded = $this->em->wrapInTransaction(fn (): bool => $this->initializeDemo());
                $io->writeln($loaded ? 'Données et comptes de démonstration créés.' : 'Base non vide : aucune donnée ni compte modifié.');
            }
        } catch (\InvalidArgumentException) {
            $io->error('Paramètres de démonstration invalides. Vérifiez les adresses et mots de passe locaux.');

            return Command::FAILURE;
        } catch (\Throwable $error) {
            // Do not print raw exception arguments or connection strings.
            $io->error('Échec de l’initialisation ('.$error::class.'). Vérifiez la configuration et les migrations.');

            return Command::FAILURE;
        } finally {
            if ($locked) {
                try {
                    $db->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
                } catch (\Throwable) {
                    $db->close();
                }
            }
        }

        return Command::SUCCESS;
    }

    private function initializeDemo(): bool
    {
        $this->dataset->assertDatabase($this->em, true);
        if (!$this->dataset->isEmpty($this->em, true)) {
            return false;
        }

        $email = User::normalizeEmail((string) getenv('DEMO_ADMIN_EMAIL'));
        $admin = $this->password('DEMO_ADMIN_PASSWORD');
        $driver = $this->password('DEMO_DRIVER_PASSWORD');
        $passenger = $this->password('DEMO_PASSENGER_PASSWORD');
        if (!str_ends_with($email, '@example.test') || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || preg_match('/^voyageur0[1-8]@example\.test$/D', $email)
            || count(array_unique([$admin, $driver, $passenger])) !== 3
        ) {
            throw new \InvalidArgumentException('Invalid demo credentials.');
        }
        $this->dataset->loadAt($this->em, $this->clock->now(), true);
        $repo = $this->em->getRepository(User::class);
        foreach (['voyageur01@example.test' => $driver, 'voyageur05@example.test' => $passenger] as $identifier => $password) {
            $user = $repo->findOneBy(['email' => $identifier]) ?? throw new \LogicException('Missing demo member.');
            $this->accounts->setPassword($user, $password);
        }
        $this->accounts->provisionAdministrator('Administration', 'Démo', $email, $admin);

        return true;
    }

    private function password(string $name): string
    {
        $password = getenv($name);
        if (!is_string($password) || strlen($password) < 24 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new \InvalidArgumentException('Invalid demo password.');
        }

        return $password;
    }
}
