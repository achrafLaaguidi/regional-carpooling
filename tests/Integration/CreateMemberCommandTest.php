<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Command\CreateMemberCommand;
use App\Repository\UserRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateMemberCommandTest extends MySqlTestCase
{
    public function testInteractiveDemoMemberHasNoAdministrativeRole(): void
    {
        $password = bin2hex(random_bytes(20));
        $tester = new CommandTester(self::getContainer()->get(CreateMemberCommand::class));
        $tester->setInputs(['Conducteur ou passager', 'Démo', $password, $password]);
        self::assertSame(Command::SUCCESS, $tester->execute(['email' => ' DEMO-MEMBER@EXAMPLE.TEST ']));
        $this->em->clear();
        $user = self::getContainer()->get(UserRepository::class)->loadUserByIdentifier('demo-member@example.test');
        self::assertNotNull($user);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertTrue(password_verify($password, $user->getPassword()));
        self::assertStringNotContainsString($password, $tester->getDisplay());
    }
}
