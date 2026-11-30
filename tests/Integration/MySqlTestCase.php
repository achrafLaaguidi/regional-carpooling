<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\DataFixtures\DemoFixtures;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class MySqlTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    protected Connection $db;
    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->db = $this->em->getConnection();

        $params = $this->db->getParams();
        if ((string) ($params['port'] ?? '') === '1' && ($params['dbname'] ?? null) === 'regional_carpooling_test') {
            self::markTestSkipped('Provision the isolated MySQL account and .env.test.local to run database tests.');
        }

        $identity = $this->db->fetchAssociative("SELECT DATABASE() AS db, SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS account");
        self::assertSame(
            ['db' => 'regional_carpooling_test', 'account' => 'regional_carpooling_test'],
            $identity,
            'Test writes must use the isolated database AND the dedicated test account.',
        );

        $this->db->beginTransaction();
        $this->transactionStarted = true;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transactionStarted) {
                $this->db->rollBack();
                $this->em->clear();
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function loadDemo(): void
    {
        self::getContainer()->get(DemoFixtures::class)->loadAt($this->em, new DateTimeImmutable('2026-12-01T12:00:00Z'));
        $this->em->clear();
    }
}
