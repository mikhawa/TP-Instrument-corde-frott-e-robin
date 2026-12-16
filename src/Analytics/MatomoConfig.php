<?php

declare(strict_types=1);

namespace App\Analytics;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Configuration du suivi d'audience Matomo (instance externe, seule ressource tierce du site).
 *
 * Désactivé par défaut : le suivi n'existe que si l'URL est une URL http(s) valide ET si l'identifiant
 * de site est un entier strictement positif. Toute valeur invalide désactive le suivi (aucune erreur).
 */
final readonly class MatomoConfig
{
    private ?string $trackerUrl;
    private ?string $siteId;

    public function __construct(
        #[Autowire('%env(string:MATOMO_URL)%')]
        string $url = '',
        #[Autowire('%env(string:MATOMO_SITE_ID)%')]
        string $siteId = '',
    ) {
        $url = trim($url);
        $siteId = trim($siteId);

        // Liste blanche stricte : schéma http(s), hôte, port et chemin sans caractère spécial (ni requête, ni fragment).
        $urlValide = 1 === preg_match('#^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~/-]*)?$#', $url);
        $idValide = 1 === preg_match('/^[1-9][0-9]{0,9}$/', $siteId);

        $this->trackerUrl = $urlValide && $idValide ? rtrim($url, '/').'/' : null;
        $this->siteId = $urlValide && $idValide ? $siteId : null;
    }

    public function isEnabled(): bool
    {
        return null !== $this->trackerUrl;
    }

    /**
     * Balises <meta> lues par `assets/matomo.js` (vide si le suivi est désactivé). Valeurs échappées pour un attribut HTML.
     */
    public function metaTags(): string
    {
        if (null === $this->trackerUrl || null === $this->siteId) {
            return '';
        }

        return \sprintf(
            '<meta name="matomo-url" content="%s"><meta name="matomo-site-id" content="%s">',
            htmlspecialchars($this->trackerUrl, \ENT_QUOTES | \ENT_SUBSTITUTE),
            htmlspecialchars($this->siteId, \ENT_QUOTES | \ENT_SUBSTITUTE),
        );
    }
}
