<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** Suivi Matomo : absent tant que non configuré, présent sur la vitrine et le back-office une fois configuré. */
final class MatomoTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    protected function tearDown(): void
    {
        $this->definir('', '');
        parent::tearDown();
    }

    private function configurer(): void
    {
        $this->definir('https://matomo.exemple.org/', '3');
    }

    /** Le processeur d'environnement lit $_ENV avant $_SERVER : les deux sont posés. */
    private function definir(string $url, string $siteId): void
    {
        $_ENV['MATOMO_URL'] = $_SERVER['MATOMO_URL'] = $url;
        $_ENV['MATOMO_SITE_ID'] = $_SERVER['MATOMO_SITE_ID'] = $siteId;
    }

    public function testAucunSuiviSansConfiguration(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        foreach (['/', '/admin/order'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('meta[name="matomo-url"]', $url);
            self::assertStringNotContainsString('matomo', (string) $client->getResponse()->getContent(), $url);
        }
    }

    public function testSuiviPresentSurLaVitrine(): void
    {
        $this->configurer();
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('head meta[name="matomo-url"][content="https://matomo.exemple.org/"]');
        self::assertSelectorExists('head meta[name="matomo-site-id"][content="3"]');
        self::assertSelectorExists('head script[defer][src*="matomo"]');
    }

    public function testSuiviPresentSurLeBackOffice(): void
    {
        $this->configurer();
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $client->request('GET', '/admin/order');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[name="matomo-url"][content="https://matomo.exemple.org/"]');
        self::assertSelectorExists('script[src*="matomo"]');
    }
}
