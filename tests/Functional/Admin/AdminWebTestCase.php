<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\DataFixtures\DemoFixtures;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

abstract class AdminWebTestCase extends WebTestCase
{
    protected const TABLES = ['booking_request', 'review', 'payment', 'booking', 'trip_segment', 'trip_stop', 'trip', 'vehicle', 'city', 'app_user'];
    protected const TABLE_BY_PAGE = [
        'user' => 'app_user', 'city' => 'city', 'vehicle' => 'vehicle', 'trip' => 'trip',
        'trip_stop' => 'trip_stop', 'trip_segment' => 'trip_segment', 'booking' => 'booking',
        'payment' => 'payment', 'review' => 'review',
    ];

    protected KernelBrowser $browser;
    protected Connection $db;
    protected int $adminId;
    protected int $memberId;
    protected string $adminEmail;
    protected string $password;
    private bool $ownsData = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->browser = self::createClient([], ['REMOTE_ADDR' => '192.0.2.'.random_int(1, 254)]);
        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $this->db = $em->getConnection();
        if ((string) ($this->db->getParams()['port'] ?? '') === '1') {
            self::markTestSkipped('Configure the isolated MySQL test database.');
        }
        self::assertSame(['db' => 'regional_carpooling_test', 'account' => 'regional_carpooling_test'], $this->identity());

        // HTTP requests reboot the kernel and use separate DB connections. Reserve
        // the empty, isolated schema for this test, then clean it explicitly.
        foreach (self::TABLES as $table) {
            self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM $table"), 'Admin HTTP tests require an empty dedicated schema.');
        }
        $this->ownsData = true;
        $container->get(DemoFixtures::class)->loadAt($em, new DateTimeImmutable('2026-12-01T12:00:00Z'));
        $this->password = bin2hex(random_bytes(16));
        $this->adminEmail = sprintf('admin-%s@example.test', bin2hex(random_bytes(6)));
        foreach ([true, false] as $isAdmin) {
            $now = new DateTimeImmutable();
            $email = $isAdmin ? $this->adminEmail : 'member@example.test';
            $user = new User('Compte', 'Fictif', $email, $now, $isAdmin ? ['ROLE_ADMIN'] : []);
            $user->setPasswordHash($container->get(UserPasswordHasherInterface::class)->hashPassword($user, $this->password), $now);
            $em->persist($user);
            $em->flush();
            if ($isAdmin) {
                $this->adminId = (int) $user->getId();
            } else {
                $this->memberId = (int) $user->getId();
            }
        }
        $em->clear();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->ownsData) {
                self::assertSame(['db' => 'regional_carpooling_test', 'account' => 'regional_carpooling_test'], $this->identity());
                $this->db->transactional(function (Connection $db): void {
                    foreach (self::TABLES as $table) {
                        $db->executeStatement("DELETE FROM $table");
                    }
                });
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function loginAs(bool $admin = true): void
    {
        $this->browser->loginUser(self::getContainer()->get(EntityManagerInterface::class)->find(
            User::class, $admin ? $this->adminId : $this->memberId,
        ), 'admin');
    }

    protected function url(string $route, array $parameters = []): string
    {
        return self::getContainer()->get(UrlGeneratorInterface::class)->generate($route, $parameters);
    }

    protected function crud(string $page, string $action = 'index'): string
    {
        $parameters = in_array($action, ['detail', 'edit', 'delete'], true)
            ? ['entityId' => (int) $this->db->fetchOne('SELECT MIN(id) FROM '.self::TABLE_BY_PAGE[$page])] : [];

        return $this->url('admin_dashboard_'.$page.'_'.$action, $parameters);
    }

    protected function submitChange(string $url, array $fields = [], string $button = 'Enregistrer'): void
    {
        $page = $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        $this->browser->submit($page->selectButton($button)->form($fields));
    }

    private function identity(): array
    {
        return $this->db->fetchAssociative("SELECT DATABASE() AS db, SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS account");
    }
}
