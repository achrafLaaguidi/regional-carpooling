<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'app:admin:create', description: 'Créer un compte administrateur sans transmettre son mot de passe en argument.')]
final class CreateAdminCommand extends CreateAccountCommand
{
    protected function isAdministrator(): bool
    {
        return true;
    }
}
