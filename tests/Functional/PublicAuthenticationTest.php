<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Service\AccountRegistrar;
use Doctrine\DBAL\{Connection, DriverManager};
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicAuthenticationTest extends WebTestCase
{
    private KernelBrowser $browser;
    private Connection $db;
    private string $email;
    private string $otherEmail;
    private string $password;
    private bool $verified = false;

    protected function setUp(): void
    {
        $this->browser = self::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $params = self::getContainer()->get(EntityManagerInterface::class)->getConnection()->getParams();
        if ((string) ($params['port'] ?? '') === '1') {
            self::markTestSkipped('Configure the isolated MySQL test database.');
        }
        $this->db = DriverManager::getConnection($params);
        self::assertSame(
            ['regional_carpooling_test', 'regional_carpooling_test'],
            $this->db->fetchNumeric("SELECT DATABASE(), SUBSTRING_INDEX(CURRENT_USER(), '@', 1)"),
        );
        $this->verified = true;
        $tag = bin2hex(random_bytes(8));
        $this->email = 'signup-'.$tag.'@example.test';
        $this->otherEmail = 'other-'.$tag.'@example.test';
        $this->password = bin2hex(random_bytes(20));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->verified) {
                $this->db->executeStatement('DELETE FROM app_user WHERE email IN (?, ?)', [$this->email, $this->otherEmail]);
                $this->db->close();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testRegistrationNormalizesEmailAndDuplicateNeverOverwritesAccount(): void
    {
        $this->browser->submit($this->registrationForm(['registration[email]' => ' '.strtoupper($this->email).' ']));
        self::assertResponseRedirects('/connexion', 303);
        $this->browser->followRedirect();
        $firstMessage = $this->browser->getCrawler()->filter('[role="status"]')->text();
        $account = $this->account($this->email);
        self::assertSame($this->email, $account['email']);
        self::assertSame(['ROLE_USER'], json_decode($account['roles'], true, flags: JSON_THROW_ON_ERROR));
        self::assertNotSame($this->password, $account['password']);
        self::assertTrue(password_verify($this->password, $account['password']));
        self::assertStringNotContainsString($account['password'], $this->browser->getResponse()->getContent());

        $this->browser->submit($this->registrationForm(['registration[firstName]' => 'Autre prénom']));
        self::assertResponseRedirects('/connexion', 303);
        $this->browser->followRedirect();
        self::assertSelectorTextSame('[role="status"]', $firstMessage);
        self::assertSame($account, $this->account($this->email));
        self::assertSame(1, $this->db->fetchOne('SELECT COUNT(*) FROM app_user WHERE email = ?', [$this->email]));
    }

    #[DataProvider('invalidRegistration')]
    public function testInvalidRegistrationCannotCreateAnAccount(string $case): void
    {
        $form = $this->registrationForm();
        $data = $form->getPhpValues();
        match ($case) {
            'email' => $data['registration']['email'] = 'invalid-address',
            'short' => $data['registration']['password'] = ['first' => 'trop-court', 'second' => 'trop-court'],
            'too_many_bytes' => $data['registration']['password'] = ['first' => str_repeat('é', 37), 'second' => str_repeat('é', 37)],
            'nul_byte' => $data['registration']['password'] = ['first' => $this->password."\0", 'second' => $this->password."\0"],
            'confirmation' => $data['registration']['password']['second'] = 'another-test-password',
            'no_token' => $data['registration']['_token'] = '',
            'extra_attributes' => $data['registration'] += ['roles' => ['ROLE_ADMIN'], 'id' => '1', 'passwordHash' => 'never'],
        };
        $before = $this->db->fetchOne('SELECT COUNT(*) FROM app_user');
        $this->browser->request('POST', '/inscription', $data);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->db->fetchOne('SELECT COUNT(*) FROM app_user'));
        self::assertStringNotContainsString($this->password, $this->browser->getResponse()->getContent());
    }

    public static function invalidRegistration(): iterable
    {
        foreach (['email', 'short', 'too_many_bytes', 'nul_byte', 'confirmation', 'no_token', 'extra_attributes'] as $case) {
            yield $case => [$case];
        }
    }

    public function testRegistrationRateLimitAppliesBeforeAnotherWrite(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->browser->submit($this->registrationForm());
            self::assertResponseRedirects('/connexion', 303);
        }
        $this->browser->submit($this->registrationForm(['registration[email]' => $this->otherEmail]));
        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertSame(0, $this->db->fetchOne('SELECT COUNT(*) FROM app_user WHERE email = ?', [$this->otherEmail]));
    }

    public function testLoginCsrfGenericFailureLocalRedirectsAndSessionRotation(): void
    {
        $this->provision();
        $form = $this->loginForm($this->email, $this->password);
        $cookie = $this->browser->getCookieJar()->get('MOCKSESSID')->getValue();
        $data = $form->getPhpValues();
        unset($data['_csrf_token']);
        $this->browser->request('POST', '/connexion', $data);
        self::assertResponseRedirects('/connexion');
        $this->browser->followRedirect();
        $message = $this->browser->getCrawler()->filter('[role="alert"]')->text();

        foreach ([$this->email, $this->otherEmail] as $email) {
            $form = $this->loginForm($email, 'wrong-password');
            $this->browser->request('POST', '/connexion', $form->getPhpValues() + ['_failure_path' => 'https://example.test/']);
            self::assertResponseRedirects('/connexion');
            $this->browser->followRedirect();
            self::assertSelectorTextSame('[role="alert"]', $message);
        }
        $form = $this->loginForm(' '.strtoupper($this->email).' ', $this->password);
        $this->browser->request('POST', '/connexion', $form->getPhpValues() + ['_target_path' => '//example.test/']);
        self::assertResponseRedirects('/compte');
        self::assertNotSame($cookie, $this->browser->getCookieJar()->get('MOCKSESSID')->getValue());
        $this->browser->followRedirect();
        self::assertSelectorTextContains('main', $this->email);
        self::assertStringContainsString('no-store', $this->browser->getResponse()->headers->get('Cache-Control'));
        $hash = $this->account($this->email)['password'];
        self::assertStringNotContainsString($hash, $this->browser->getResponse()->getContent());
        $token = $this->browser->getRequest()->getSession()->get('_security_public_site');
        self::assertIsString($token);
        self::assertStringNotContainsString($hash, $token);
        self::assertStringContainsString(hash('crc32c', $hash), $token);
    }

    public function testLoginThrottleTreatsNormalizedAliasesAsOneAccount(): void
    {
        $this->provision();
        for ($i = 0; $i < 5; ++$i) {
            $this->browser->submit($this->loginForm($i % 2 ? $this->email : ' '.strtoupper($this->email).' ', 'wrong-password'));
            self::assertResponseRedirects('/connexion');
        }
        $this->browser->submit($this->loginForm($this->email, $this->password));
        self::assertResponseRedirects('/connexion');
        $this->browser->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testAccountTargetsOnlySessionUserAndRejectsProtectedFields(): void
    {
        $this->provision();
        $this->provision(other: true);
        $this->browser->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
        $this->browser->request('POST', '/compte', ['profile' => ['firstName' => 'Anonyme', 'lastName' => 'Test']]);
        self::assertResponseRedirects('/connexion');
        $this->login();
        $before = $this->account($this->email);
        $other = $this->account($this->otherEmail);
        $url = '/compte?id='.$other['id'];
        $page = $this->browser->request('GET', $url);
        self::assertSelectorTextContains('main', $this->email);
        self::assertSelectorTextNotContains('main', $this->otherEmail);
        $form = $page->selectButton('Enregistrer')->form(['profile[firstName]' => 'Nouveau']);
        $data = $form->getPhpValues();
        $injected = $data;
        $injected['profile'] += ['id' => $other['id'], 'roles' => ['ROLE_ADMIN'], 'email' => $this->otherEmail, 'password' => 'never'];
        $this->browser->request('POST', $url, $injected);
        self::assertResponseStatusCodeSame(422);
        $noCsrf = $data;
        $noCsrf['profile']['_token'] = 'invalid';
        $this->browser->request('POST', $url, $noCsrf);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($before, $this->account($this->email));
        $this->browser->request('POST', $url, $data);
        self::assertResponseRedirects('/compte', 303);
        $before['first_name'] = 'Nouveau';
        self::assertSame($before, $this->account($this->email));
        self::assertSame($other, $this->account($this->otherEmail));
    }

    public function testLogoutRequiresPostAndCsrfAndInvalidatesSession(): void
    {
        $this->provision();
        $this->login();
        $this->browser->request('GET', '/deconnexion');
        self::assertResponseStatusCodeSame(405);
        $this->browser->request('POST', '/deconnexion', ['_csrf_token' => 'invalid']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/');
        self::assertSelectorExists('nav a[href="/compte"]');
        $this->browser->submitForm('Se déconnecter');
        self::assertResponseRedirects('/');
        $this->browser->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testPasswordReplacementInvalidatesExistingSession(): void
    {
        $this->provision();
        $this->login();
        $this->db->update('app_user', [
            'password' => password_hash(bin2hex(random_bytes(20)), PASSWORD_BCRYPT, ['cost' => 4]),
        ], ['email' => $this->email]);
        $this->browser->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testPublicAndAdminFirewallsDoNotShareAuthentication(): void
    {
        $this->provision();
        $this->provision(other: true, admin: true);
        $this->login();

        $this->browser->request('GET', '/admin');
        self::assertResponseRedirects('/admin/login');
        $this->browser->submit($this->loginForm($this->email, $this->password, '/admin/login'));
        self::assertResponseRedirects('/admin');
        $this->browser->followRedirect();
        self::assertResponseStatusCodeSame(403);

        $this->browser->submit($this->loginForm($this->otherEmail, $this->password, '/admin/login'));
        self::assertResponseRedirects('/admin');
        $this->browser->followRedirect();
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', '/compte');
        self::assertSelectorTextContains('main', $this->email);
        self::assertSelectorTextNotContains('main', $this->otherEmail);
    }

    private function registrationForm(array $overrides = []): \Symfony\Component\DomCrawler\Form
    {
        return $this->browser->request('GET', '/inscription')->selectButton('Créer mon compte')->form($overrides + [
            'registration[firstName]' => 'Prénom',
            'registration[lastName]' => 'Compte',
            'registration[email]' => $this->email,
            'registration[password][first]' => $this->password,
            'registration[password][second]' => $this->password,
        ]);
    }

    private function provision(bool $other = false, bool $admin = false): void
    {
        $registrar = self::getContainer()->get(AccountRegistrar::class);
        $method = $admin ? 'provisionAdministrator' : 'register';
        $registrar->{$method}('Prénom', 'Compte', $other ? $this->otherEmail : $this->email, $this->password);
    }

    private function loginForm(string $email, string $password, string $path = '/connexion'): \Symfony\Component\DomCrawler\Form
    {
        return $this->browser->request('GET', $path)->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
    }

    private function login(): void
    {
        $this->browser->submit($this->loginForm($this->email, $this->password));
        self::assertResponseRedirects('/compte');
    }

    private function account(string $email): array
    {
        return $this->db->fetchAssociative(
            'SELECT id, first_name, last_name, email, roles, password FROM app_user WHERE email = ?',
            [$email],
        );
    }
}
