<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Command\CreateAdminCommand;
use App\Entity\User;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateAdminCommandTest extends MySqlTestCase
{
    public function testInteractiveProvisioningHashesAndRejectsDuplicate(): void
    {
        $application = new Application();
        $application->addCommand(self::getContainer()->get(CreateAdminCommand::class));
        $tester = new CommandTester($application->find('app:admin:create'));
        $password = bin2hex(random_bytes(20));
        $tester->setInputs(['Admin', 'Test', $password, $password]);
        self::assertSame(Command::SUCCESS, $tester->execute(['email' => ' ADMIN@EXAMPLE.TEST ']));
        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'admin@example.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
        self::assertNotSame($password, $user->getPassword());
        self::assertTrue(password_verify($password, $user->getPassword()));
        self::assertStringNotContainsString($password, $tester->getDisplay());
        self::assertStringNotContainsString($user->getPassword(), $tester->getDisplay());

        $tester->setInputs([]);
        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'admin@example.test']));
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
        self::assertSame(Command::INVALID, $tester->execute(['email' => 'not an email']));
        self::assertSame(Command::INVALID, $tester->execute(['email' => 'another@example.test'], ['interactive' => false]));
        $tester->setInputs(['Admin', 'Test', 'too-short', 'different']);
        self::assertSame(Command::INVALID, $tester->execute(['email' => 'another@example.test']));
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }
}
