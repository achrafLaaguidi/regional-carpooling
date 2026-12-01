<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'app:member:create', description: 'Créer un compte membre sans transmettre son mot de passe en argument.')]
final class CreateMemberCommand extends CreateAccountCommand
{
    protected function isAdministrator(): bool
    {
        return false;
    }
}
