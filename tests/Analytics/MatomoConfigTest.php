<?php

declare(strict_types=1);

namespace App\Tests\Analytics;

use App\Analytics\MatomoConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatomoConfigTest extends TestCase
{
    public function testDesactiveParDefaut(): void
    {
        $config = new MatomoConfig('', '');

        self::assertFalse($config->isEnabled());
        self::assertSame('', $config->metaTags());
    }

    public function testActiveAvecUneUrlEtUnIdentifiantValides(): void
    {
        $config = new MatomoConfig('https://matomo.exemple.org', '3');

        self::assertTrue($config->isEnabled());
        self::assertSame(
            '<meta name="matomo-url" content="https://matomo.exemple.org/"><meta name="matomo-site-id" content="3">',
            $config->metaTags(),
        );
    }

    #[DataProvider('valeursInvalides')]
    public function testToutesValeursInvalidesDesactivent(string $url, string $siteId): void
    {
        self::assertFalse((new MatomoConfig($url, $siteId))->isEnabled());
    }

    /** @return iterable<string, array{string, string}> */
    public static function valeursInvalides(): iterable
    {
        yield 'url seule' => ['https://matomo.exemple.org/', ''];
        yield 'id seul' => ['', '3'];
        yield 'id non numérique' => ['https://matomo.exemple.org/', '3"><script>'];
        yield 'id nul' => ['https://matomo.exemple.org/', '0'];
        yield 'schéma javascript' => ['javascript:alert(1)', '3'];
        yield 'url avec guillemet' => ['https://matomo.exemple.org/"><script>alert(1)</script>', '3'];
        yield 'url avec requête' => ['https://matomo.exemple.org/?a=1', '3'];
        yield 'url relative' => ['//matomo.exemple.org/', '3'];
        yield 'url avec apostrophe' => ["https://matomo.exemple.org/a'b", '3'];
    }
}
