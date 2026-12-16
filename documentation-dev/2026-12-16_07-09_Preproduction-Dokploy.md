# Préproduction Dokploy (robin.cf2m.tech)

- **Date** : 2026-12-16 07:09
- **Branche** : goToPreproduct

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | recueil des choix (HTTPS, démo, emails, base), orchestration, rédaction de la fiche et de la mémoire |
| devops | sonnet | image de prod multi-étapes, compose de préprod, entrypoint, nginx, `.env.preprod.dist`, fixtures en prod, guide `vps-preprod.md` ; stack validée en local |
| auditeur-securite | opus | audit de la config : 2 hautes bloquantes (H-1 réseau `dokploy-network` partagé, H-2 `.env` Dokploy dans le contexte de build), 1 moyenne, 11 basses ; `composer audit` sans vulnérabilité |
| verificateur | haiku | OK : 762 tests, lints, PHPStan, CS-Fixer, `composer validate`, syntaxe compose et entrypoint (avant correctifs) |
| devops | sonnet | correctifs H-1, H-2, B-1, B-2, B-4 à B-9 ; compose déplacé dans `docker/preprod/compose.yaml` ; revalidé en local en simulant le `.env` de Dokploy |
| verificateur | haiku | vérification finale (voir « Vérification ») |

**Échecs et reprises** : premier test local de `devops` : miniatures Liip en 500 (volume `media` créé par nginx en root) → service `volumes-init` (`chown 33:33`). Audit → renvoi à `devops` pour les correctifs.

## Fichier(s) modifié(s)

- `docker/preprod/Dockerfile` — créé
- `docker/preprod/php.ini` — créé
- `docker/preprod/entrypoint.sh` — créé
- `docker/preprod/nginx.conf` — créé
- `docker/preprod/compose.yaml` — créé
- `compose.preprod.yaml` — créé puis supprimé (déplacé dans `docker/preprod/`)
- `.dockerignore` — créé
- `.env.preprod.dist` — créé
- `.gitignore` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/bundles.php` — modifié
- `config/packages/zenstruck_foundry.yaml` — modifié
- `config/reference.php` — modifié
- `docs/devops/vps-preprod.md` — créé
- `docs/devops/docker-setup.md` — modifié
- `README.md` — modifié

## Résumé des changements

- Choix de l'utilisateur : HTTPS Let's Encrypt via Dokploy/Traefik ; démo complète telle quelle (comptes de démo publics, risque H1 accepté) ; Mailpit capturant les emails, interface sur `mail.robin.cf2m.tech` protégée par `MP_UI_AUTH` ; MariaDB dans le compose, non exposée, sans phpMyAdmin.
- Image `php` (8.5-fpm, `php.ini-production`, `composer install --no-dev`, `asset-map:compile`, `cache:warmup`, code en `root`, `www-data` n'écrit que dans `var/` et les volumes) et image `nginx` embarquant `public/` (HSTS, journaux sans query string, fichiers cachés refusés, `/uploads/` limité aux images, `HTTP_PROXY` vidé).
- `docker/preprod/compose.yaml` : `nginx`, `php`, `database`, `mailer`, `volumes-init` ; aucun port publié ; alias uniques `tp-cordes-php` / `-db` / `-mailer` ; **Isolated Deployment** obligatoire dans Dokploy ; secrets exigés (`:?`) ; `TRUSTED_HOSTS` fixé dans le compose ; `LOCK_DSN`, `MESSENGER_TRANSPORT_DSN`, `APP_SHARE_DIR` déclarés.
- Entrypoint : attente de la base, migrations, chargement de la démo seulement si `LOAD_DEMO_DATA=1` et base vide, puis php-fpm.
- `doctrine/doctrine-fixtures-bundle` et `zenstruck/foundry` passés en `require` et activés en `prod` (chargement de la démo en préprod).
- Guide Dokploy pas à pas dans `docs/devops/vps-preprod.md`.

## Raison

Demande de l'utilisateur : préparer le site pour un déploiement Docker sur Dokploy à `robin.cf2m.tech`. Traite H2, M1, HSTS et TRUSTED_HOSTS / TRUSTED_PROXIES de l'audit de l'étape 12.

## Vérification

`verificateur` (avant correctifs) : **OK**, 762 tests, lints, PHPStan, CS-Fixer. Vérification finale après correctifs : **OK** (aucun fichier PHP / Twig / `config/` modifié depuis, PHPUnit non relancé ; compose valide avec `TRUSTED_HOSTS` = `^robin\.cf2m\.tech$` ; `nginx -t` OK ; entrypoint, `lint:container`, `lint:yaml` OK ; plus aucune référence à `compose.preprod.yaml`).

**Reportés** : B-3 (CSP complète, à tester avec Turbo), B-10 (images épinglées par empreinte), B-11 (limiteurs et sessions remis à zéro au redémarrage). M-1 : `TRUSTED_PROXIES=PRIVATE_SUBNETS` conservé, vérifier `forwardedHeaders` de Traefik et un éventuel Cloudflare sur le serveur.

## Mémoire

`.claude/MEMORY.md` : point de reprise, « À faire » (préproduction préparée), décisions préprod, points ouverts.

## Message de commit proposé

```
fix: durcir la préproduction Dokploy (réseau isolé, compose déplacé dans docker/preprod, nginx et image)
```
