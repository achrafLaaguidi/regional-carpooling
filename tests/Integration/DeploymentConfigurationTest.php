<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Command\InitializeDeploymentCommand;
use App\Service\{AccountRegistrar, DemoDataset};
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class DeploymentConfigurationTest extends CommittedBusinessTestCase
{
    public function testCommandRejectsTestDatabaseEvenWithProductionFlagsAndDemoEnabled(): void
    {
        $tester = new CommandTester(new InitializeDeploymentCommand(
            $this->em,
            self::getContainer()->get(DemoDataset::class),
            self::getContainer()->get(AccountRegistrar::class),
            $this->clock,
            true,
            'prod',
            false,
        ));
        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('schéma Compose dédiés', $tester->getDisplay());
        self::assertSame(0, $this->observer->fetchOne('SELECT COUNT(*) FROM booking'));
        self::assertFalse($this->em->getConnection()->isTransactionActive());
    }
}
