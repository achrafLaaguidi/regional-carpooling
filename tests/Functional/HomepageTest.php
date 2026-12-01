<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomepageTest extends WebTestCase
{
    public function testHomepageIsAvailable(): void
    {
        $client = self::createClient();
        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextSame('h1', 'Plateforme de covoiturage régional');
        self::assertSelectorExists('link[href="/styles/app.css"]');
        self::assertSelectorExists('link[href="/vendor/leaflet/leaflet.css"]');
        self::assertSelectorExists('a[href="#contenu"]');
        self::assertSelectorExists('main#contenu');
        self::assertSelectorExists('button[data-nav-toggle][aria-controls="public-nav-links"]');
        self::assertSelectorExists('#public-nav-links a[href="/trajets"]');
        self::assertSelectorExists('label[for="trip_search_origin"]');
        self::assertSelectorExists('label[for="trip_search_destination"]');
    }
}
