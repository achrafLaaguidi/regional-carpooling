<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

final class AdminSecurityTest extends AdminWebTestCase
{
    public function testAnonymousCannotUseAnyCrudAndLoginIsPublic(): void
    {
        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', '/admin/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="_csrf_token"]');
        $this->browser->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');

        foreach (array_keys(self::TABLE_BY_PAGE) as $page) {
            $this->browser->request('GET', $this->crud($page));
            self::assertResponseRedirects('/admin/login');
            $this->browser->request('GET', $this->crud($page, 'detail'));
            self::assertResponseRedirects('/admin/login');
            foreach (['new', 'edit', 'delete', 'batch_delete'] as $action) {
                $this->browser->request('POST', $this->crud($page, $action));
                self::assertResponseRedirects('/admin/login');
            }
        }
        $this->browser->request('POST', $this->url('admin_manage_city_new'));
        self::assertResponseRedirects('/admin/login');
        self::assertSame(8, (int) $this->db->fetchOne('SELECT COUNT(*) FROM city'));
    }

    public function testMemberCannotUseDashboardOrAnyCrud(): void
    {
        $this->loginAs(false);
        $this->browser->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
        foreach (array_keys(self::TABLE_BY_PAGE) as $page) {
            foreach (['index', 'detail', 'autocomplete', 'render_filters'] as $action) {
                $this->browser->request('GET', $this->crud($page, $action));
                self::assertResponseStatusCodeSame(403);
            }
            foreach (['new', 'edit', 'delete', 'batch_delete'] as $action) {
                $this->browser->request('POST', $this->crud($page, $action));
                self::assertResponseStatusCodeSame(403);
            }
        }
        $this->browser->request('POST', $this->url('admin_manage_city_new'));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(8, (int) $this->db->fetchOne('SELECT COUNT(*) FROM city'));
    }

    public function testAdminCanReadAllEntitiesAndDatabaseMetrics(): void
    {
        $this->loginAs();
        $this->browser->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#admin-metrics', 'Trajets publiés');
        self::assertSelectorTextSame('#admin-metrics dd', (string) $this->db->fetchOne('SELECT COUNT(*) FROM app_user'));
        self::assertSelectorTextContains('.user-name', 'Compte Fictif');
        foreach (array_keys(self::TABLE_BY_PAGE) as $page) {
            $this->browser->request('GET', $this->crud($page));
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('table');
            $this->browser->request('GET', $this->crud($page, 'detail'));
            self::assertResponseIsSuccessful();
            $this->browser->request('GET', $this->crud($page, 'autocomplete'));
            self::assertResponseStatusCodeSame(404);
        }
        $this->browser->request('GET', $this->url('admin_dashboard_booking_index', [
            'query' => 'DEMO-003', 'filters' => ['status' => ['comparison' => '=', 'value' => 'confirmed']],
        ]));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'DEMO-003');
        self::assertSelectorTextNotContains('table', 'DEMO-007');
    }

    public function testAuthenticationRequiresCsrfAndRemainsOnLocalRoutes(): void
    {
        $this->browser->request('POST', '/admin/login', ['_username' => $this->adminEmail, '_password' => $this->password]);
        self::assertResponseRedirects('/admin/login');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Connexion impossible');

        $login = $this->browser->getCrawler()->selectButton('Se connecter')->form([
            '_username' => $this->adminEmail, '_password' => 'invalid-test-password',
        ]);
        $this->browser->submit($login);
        self::assertResponseRedirects('/admin/login');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Connexion impossible');

        $login = $this->browser->getCrawler()->selectButton('Se connecter')->form([
            '_username' => strtoupper($this->adminEmail), '_password' => $this->password,
        ]);
        $this->browser->submit($login);
        self::assertResponseRedirects('/admin');
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();

        $this->browser->request('GET', '/admin/logout');
        self::assertResponseStatusCodeSame(405);
        $this->browser->request('POST', '/admin/logout');
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        $this->browser->submitForm('Se déconnecter');
        self::assertResponseRedirects('/admin/login');
        $this->browser->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');
    }

    public function testLoginThrottlingBlocksRepeatedFailures(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $login = $this->browser->request('GET', '/admin/login');
            $this->browser->submit($login->selectButton('Se connecter')->form([
                '_username' => $this->adminEmail, '_password' => 'invalid-test-password',
            ]));
            self::assertResponseRedirects('/admin/login');
        }
        $login = $this->browser->request('GET', '/admin/login');
        $this->browser->submit($login->selectButton('Se connecter')->form([
            '_username' => $this->adminEmail, '_password' => $this->password,
        ]));
        self::assertResponseRedirects('/admin/login');
        $this->browser->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');
    }

    public function testReviewCommentIsShownAsText(): void
    {
        $this->db->executeStatement('UPDATE review SET comment = ?', ['<em>Commentaire fictif</em>']);
        $this->loginAs();
        $this->browser->request('GET', $this->crud('review', 'detail'));
        self::assertResponseIsSuccessful();
        $html = $this->browser->getResponse()->getContent();
        self::assertStringContainsString('&lt;em&gt;Commentaire fictif&lt;/em&gt;', $html);
        self::assertStringNotContainsString('<em>Commentaire fictif</em>', $html);
    }
}
