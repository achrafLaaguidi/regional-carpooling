<?php

declare(strict_types=1);

use App\Entity\User;
use App\Kernel;
use App\Service\AccountRegistrar;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
require dirname(__DIR__).'/bootstrap.php';

function emitRegistrationEvent(array $event): void
{
    fwrite(STDOUT, json_encode($event, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

try {
    if (PHP_SAPI !== 'cli' || count($argv) !== 2 || !preg_match('/^race-[a-f0-9]{16}@example\.test$/D', User::normalizeEmail($argv[1]))) {
        throw new LogicException('Registration worker only accepts an isolated fixture email.');
    }
    $kernel = new Kernel('test', true);
    $kernel->boot();
    $container = $kernel->getContainer();
    $db = $container->get('doctrine')->getConnection();
    if (['regional_carpooling_test', 'regional_carpooling_test'] !== $db->fetchNumeric("SELECT DATABASE(), SUBSTRING_INDEX(CURRENT_USER(), '@', 1)")) {
        throw new LogicException('Registration worker requires the isolated test account.');
    }
    $db->executeStatement('SET SESSION innodb_lock_wait_timeout = 6');
    emitRegistrationEvent(['event' => 'starting', 'connection' => (int) $db->fetchOne('SELECT CONNECTION_ID()'), 'version' => PHP_VERSION]);
    $outcome = 'committed';
    try {
        $container->get('test.service_container')->get(AccountRegistrar::class)
            ->register('Second', 'Inscription', $argv[1], bin2hex(random_bytes(20)));
    } catch (UniqueConstraintViolationException) {
        $outcome = 'duplicate';
    }
    emitRegistrationEvent(['event' => 'result', 'status' => $outcome, 'active' => $db->isTransactionActive()]);
    $kernel->shutdown();
    exit(0);
} catch (Throwable $error) {
    emitRegistrationEvent(['event' => 'unexpected', 'type' => get_class($error)]);
    exit(2);
}
