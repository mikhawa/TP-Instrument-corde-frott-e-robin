<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Garde contre un CDN (polices, scripts, images) : aucune ressource chargée par le navigateur
 * ne doit pointer vers une URL externe. Les liens `<a href>`, les crédits et les emails sont exclus.
 */
final class AucuneRessourceExterneTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';

    public function testAucuneUrlExterneChargeeDansLesGabaritsTwig(): void
    {
        $finder = (new Finder())->files()->in(self::RACINE.'/templates')->name('*.twig')->notPath('emails');
        $motifs = [
            '/<(?:link|script|img|source|iframe|video|audio)\b[^>]*\b(?:src|href|srcset|poster)\s*=\s*["\'](?:https?:)?\/\//i',
            '/\burl\(\s*["\']?(?:https?:)?\/\//i',
            '/@import\s+["\']?(?:https?:)?\/\//i',
        ];

        $nombre = 0;
        foreach ($finder as $fichier) {
            ++$nombre;
            $contenu = $fichier->getContents();
            foreach ($motifs as $motif) {
                self::assertSame(
                    0,
                    preg_match($motif, $contenu, $correspondance),
                    \sprintf('Ressource externe chargée dans %s : %s', $fichier->getRelativePathname(), $correspondance[0] ?? ''),
                );
            }
        }
        self::assertGreaterThan(10, $nombre, 'Les gabarits doivent être analysés.');
    }

    public function testAucuneUrlExterneDansLesFeuillesDeStyle(): void
    {
        $finder = (new Finder())->files()->in(self::RACINE.'/assets/styles')->name('*.css');

        $nombre = 0;
        foreach ($finder as $fichier) {
            ++$nombre;
            $contenu = $fichier->getContents();
            self::assertSame(0, preg_match('/url\(\s*["\']?(?:https?:)?\/\//i', $contenu), 'url() externe dans '.$fichier->getFilename());
            self::assertSame(0, preg_match('/@import\s+(?:url\(\s*)?["\']?(?:https?:)?\/\//i', $contenu), '@import externe dans '.$fichier->getFilename());
        }
        self::assertGreaterThan(2, $nombre, 'Les feuilles de style doivent être analysées.');
    }

    public function testLeScriptPrincipalNImporteAucunModuleExterne(): void
    {
        $contenu = (string) file_get_contents(self::RACINE.'/assets/app.js');

        self::assertSame(0, preg_match('/import\s[^;]*["\']https?:\/\//', $contenu), 'import de module externe dans app.js');
    }

    /**
     * Seule exception possible : Matomo, et seulement si configuré. Les gabarits ne contiennent donc aucune URL
     * externe en dur (elle vient de MATOMO_URL) et le script du suivi n'en contient pas non plus.
     */
    public function testMatomoNEstJamaisEnDurDansLeCodeFront(): void
    {
        $script = (string) file_get_contents(self::RACINE.'/assets/matomo.js');
        self::assertSame(0, preg_match('#(?:https?:)?//[a-z0-9.-]+\.[a-z]{2,}#i', $script), 'URL en dur dans matomo.js');

        foreach ((new Finder())->files()->in(self::RACINE.'/templates')->name('*.twig') as $fichier) {
            self::assertStringNotContainsStringIgnoringCase('matomo.cf2m', $fichier->getContents(), $fichier->getRelativePathname());
        }
    }
}
