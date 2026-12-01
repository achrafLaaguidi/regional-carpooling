<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Service\AccountRegistrar;
use App\Tests\Support\PhpWorker;

final class ConcurrentRegistrationTest extends CommittedBusinessTestCase
{
    public function testNormalizedDuplicatesAreArbitratedByMySqlUniqueIndex(): void
    {
        $email = 'race-'.bin2hex(random_bytes(8)).'@example.test';
        $password = bin2hex(random_bytes(20));
        $db = $this->em->getConnection();
        $deadline = hrtime(true) + 12_000_000_000;
        $db->beginTransaction();
        try {
            self::getContainer()->get(AccountRegistrar::class)->register('Premier', 'Inscription', $email, $password);
            $worker = new PhpWorker('register', [' '.strtoupper($email).' '], $deadline);
            $event = $worker->event('starting');
            self::assertSame(PHP_VERSION, $event['version']);
            self::assertNotContains($event['connection'], [
                (int) $db->fetchOne('SELECT CONNECTION_ID()'),
                (int) $this->observer->fetchOne('SELECT CONNECTION_ID()'),
            ]);
            $this->assertInsertWaiting($event['connection']);
            self::assertSame(0, $this->observer->fetchOne('SELECT COUNT(*) FROM app_user WHERE email = ?', [$email]));
            $db->commit();

            $result = $worker->event('result');
            self::assertSame('duplicate', $result['status']);
            self::assertFalse($result['active']);
            $worker->finish();
            $rows = $this->observer->fetchAllAssociative('SELECT first_name, email, roles, password FROM app_user WHERE email = ?', [$email]);
            self::assertCount(1, $rows);
            self::assertSame(['Premier', $email, ['ROLE_USER']], [
                $rows[0]['first_name'], $rows[0]['email'], json_decode($rows[0]['roles'], true, flags: JSON_THROW_ON_ERROR),
            ]);
            self::assertTrue(password_verify($password, $rows[0]['password']));
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
            if (isset($worker)) {
                $worker->close();
            }
            $this->observer->delete('app_user', ['email' => $email]);
        }
    }

    private function assertInsertWaiting(int $connection): void
    {
        $deadline = hrtime(true) + 4_000_000_000;
        do {
            foreach ($this->observer->fetchAllAssociative('SHOW FULL PROCESSLIST') as $row) {
                if ((int) $row['Id'] === $connection && str_contains((string) $row['Info'], 'INSERT INTO app_user')) {
                    return;
                }
            }
            usleep(10_000);
        } while (hrtime(true) < $deadline);

        self::fail('The second registration did not reach the locked unique index.');
    }
}
