# Environnement Docker de développement

Stack de dev définie par `compose.yaml` à la racine (nom de projet `tp-cordes-frottees`). Toutes les commandes PHP, Composer et Symfony s'exécutent dans le conteneur `php`.

Voir aussi : [vue d'ensemble de l'architecture](../architecture/overview.md), [intégration continue GitHub Actions](github-actions.md) (mêmes contrôles qualité et tests, lancés sur le runner).

## Services

| Service | Image | Port hôte | Rôle |
|---|---|---|---|
| `nginx` | `nginx:1.28-alpine` | `127.0.0.1:8000` → 80 | Serveur HTTP, front controller Symfony |
| `php` | build `docker/php` (`php:8.5-fpm`) | aucun (9000 interne) | PHP-FPM, Composer, console Symfony |
| `database` | `mariadb:11.4` | aucun (3306 interne) | Base de données |
| `phpmyadmin` | `phpmyadmin:5` | `127.0.0.1:8080` → 80 | Interface d'administration de la base |
| `mailer` | `axllent/mailpit:latest` | `127.0.0.1:8025` → 8025 | Interface web des emails ; SMTP sur `mailer:1025` (réseau interne) |

Accès depuis l'hôte : site <http://localhost:8000>, phpMyAdmin <http://localhost:8080>, Mailpit <http://localhost:8025>.

### Ports publiés uniquement sur la boucle locale

Les trois ports sont liés à `127.0.0.1` dans `compose.yaml` : ils ne sont pas joignables depuis le réseau local (phpMyAdmin et Mailpit n'ont pas d'authentification). Aucun autre port n'est publié (`php` : 9000 et `database` : 3306 restent internes). Depuis Windows, `http://localhost:<port>` fonctionne (Docker Desktop relaie la boucle locale de Windows ; vérifié en `127.0.0.1` depuis WSL). Si un navigateur Windows n'y accède pas, utiliser `127.0.0.1` plutôt que `localhost` (résolution IPv6 `::1`). Accès par l'IP du réseau local (autre machine) volontairement impossible.

### En-têtes de sécurité et divulgation

`docker/nginx/default.conf`, au niveau `server`, avec `always` : `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, et `server_tokens off` (pas de version de Nginx). Les `location` n'utilisent aucun `add_header` : elles héritent des en-têtes (`expires` n'est pas concerné). **Si un `add_header` est ajouté dans une `location`, il annule les en-têtes hérités : les y répéter.** Vérifiés sur `/`, `/catalogue`, `/uploads/products/*` et `/media/cache/*` (la route `/media/cache/resolve/...` passe par PHP, la miniature générée est servie par Nginx). `expose_php = Off` dans `docker/php/php.ini` (plus d'`X-Powered-By`). `frame-ancestors 'none'` n'affecte pas la toolbar ni le profiler Symfony.

### Chaîne de requête

```
navigateur ──► nginx:80 ──(fastcgi php:9000)──► php-fpm ──► database:3306
                                                   └──► mailer:1025 (SMTP)
```

- `nginx` ne transmet à PHP que `/index.php` ; tout autre fichier `.php` renvoie 404.
- `/uploads/products/` est servi directement par Nginx (cache 7 jours).
- `client_max_body_size 12M` (`docker/nginx/default.conf`), cohérent avec `upload_max_filesize = 10M` et `post_max_size = 12M` (`docker/php/php.ini`).

### Dépendances et démarrage

- `php` attend `database` en `service_healthy`.
- `phpmyadmin` attend `database` en `service_healthy`.
- `nginx` attend `php` (`depends_on` simple, sans condition).
- `database` : healthcheck `healthcheck.sh --connect --innodb_initialized` (toutes les 10 s, 30 s de démarrage).
- `mailer` : healthcheck `/mailpit readyz`.
- `php` et `nginx` : **aucun healthcheck** (point ouvert, voir ci-dessous).

## Volumes et montages

| Montage | Mode | Usage |
|---|---|---|
| `.` → `/var/www/html` (nginx) | `ro` | Code servi, lecture seule |
| `./docker/nginx/default.conf` → `/etc/nginx/conf.d/default.conf` | `ro` | Configuration Nginx |
| `.` → `/var/www/html` (php) | lecture-écriture | Code, `vendor/`, `var/`, `public/uploads/` |
| `database_data` → `/var/lib/mysql` | volume nommé | Données MariaDB, conservées par `docker compose down` |
| `./docker/mariadb/init-test-db.sh` → `/docker-entrypoint-initdb.d/` | `ro` | Droits sur la base de test |

Les fichiers `public/uploads/`, `public/media/` (cache Liip) et `vendor/` sont ignorés par Git (`.gitignore`) : ils sont générés dans le dépôt local.

## Dossier `docker/`

### `docker/php/Dockerfile`

- Base `php:8.5-fpm`. Extensions : `intl`, `pdo_mysql`, `gd`, `imagick`, `opcache`, `zip` (installées via `install-php-extensions`).
- Paquets système : `git`, `unzip`.
- Composer copié depuis `composer:2`.
- `php.ini` copié dans `conf.d/zz-app.ini` (`expose_php = Off`, `memory_limit = 512M`, `date.timezone = Europe/Paris`, OPcache avec `validate_timestamps = 1`, adapté au dev).
- Utilisateur `app` créé avec les UID/GID de l'hôte (arguments de build `UID` et `GID`, alimentés par `HOST_UID` et `HOST_GID`, valeur par défaut `1000`). Les fichiers créés par Composer ont ainsi le propriétaire de l'utilisateur WSL.
- `WORKDIR /var/www/html`, `USER app`.

### `docker/nginx/default.conf`

Cf. section « Chaîne de requête ». Le `server_name` est `localhost` ; aucun `default_server` n'est défini (point ouvert, voir ci-dessous).

### `docker/mariadb/init-test-db.sh`

Accorde à l'utilisateur applicatif (`MARIADB_USER`) les droits sur `${MARIADB_DATABASE}_test%` (la base `app_test` et les variantes `app_test<TEST_TOKEN>` de ParaTest). Le script est :

- exécuté automatiquement par l'image MariaDB **uniquement à la création d'un volume vide** ;
- à relancer à la main sur un volume existant (idempotent) :

```bash
docker compose exec database sh /docker-entrypoint-initdb.d/init-test-db.sh
```

## Base de test

La base de test est dérivée de `DATABASE_URL` : `config/packages/doctrine.yaml` ajoute le suffixe `_test%env(default::TEST_TOKEN)%` en environnement `test`. Avec la valeur par défaut, la base est `app_test`.

```bash
docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate --env=test -n
```

## Variables d'environnement

Ordre de priorité (Symfony) : variables réelles de l'environnement > `.env.$APP_ENV.local` > `.env.$APP_ENV` > `.env`. Les variables passées au conteneur par `compose.yaml` ont donc priorité sur les fichiers `.env`.

| Variable | Où elle est définie | Valeur de dev |
|---|---|---|
| `DATABASE_URL` | `compose.yaml` (service `php`), `.env` | `mysql://app:app_dev_password@database:3306/app?serverVersion=11.4.0-MariaDB&charset=utf8mb4` |
| `MAILER_DSN` | `compose.yaml` (service `php`), `.env` | `smtp://mailer:1025` |
| `MAILER_DSN` (test) | `phpunit.dist.xml` (`force="true"`) | `null://null` |
| `APP_SECRET` | `.env` (vide), `.env.dev` (valeur de dev), `.env.test` | voir ci-dessous |
| `APP_ENV` | `.env` | `dev` |
| `MESSENGER_TRANSPORT_DSN` | `.env` | `doctrine://default?auto_setup=0` |
| `LOCK_DSN` | `.env` | `flock` |
| `DEFAULT_URI` | `.env` | `http://localhost` |
| `HOST_UID`, `HOST_GID` | à définir dans l'environnement hôte (build) | `1000` par défaut |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` | substitution dans `compose.yaml` | `app`, `app`, `app_dev_password`, `root_dev_password` |

Points de vigilance :

- `DATABASE_URL` et `MAILER_DSN` sont écrits **deux fois** (`.env` et `compose.yaml`). Si `DB_USER` ou `DB_PASSWORD` changent, il faut mettre à jour `.env` ou passer le `DB_*` au conteneur, sinon Symfony et MariaDB divergent. Un `.env.local` (ignoré par Git) peut surcharger les valeurs, en le passant à Compose : `docker compose --env-file .env.local up -d`.
- `.env.test` fournit `APP_SECRET` et `MAILER_DSN=null://null`, mais la variable de `compose.yaml` l'emporte : c'est pour cela que `phpunit.dist.xml` force `MAILER_DSN=null://null`. Aucun email de test ne doit partir vers Mailpit.
- `APP_SECRET` vide dans `.env` : en dev, la valeur de `.env.dev` s'applique. **Préproduction et production doivent fournir `APP_SECRET` par variable d'environnement** (jamais dans un fichier commité).

## Commandes courantes

```bash
# Démarrer ou reconstruire la stack
docker compose up -d --build

# Arrêter (la base est conservée)
docker compose down

# Shell dans le conteneur php
docker compose exec php bash

# Dépendances PHP
docker compose exec php composer install
docker compose exec php composer require <paquet>

# Migrations
docker compose exec php php bin/console make:migration
docker compose exec php php bin/console doctrine:migrations:migrate -n

# Données de démo (fixtures Foundry)
docker compose exec php php bin/console doctrine:fixtures:load -n

# Contrôles statiques
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/

# Workflow (graphe DOT)
docker compose exec php php bin/console workflow:dump order_process

# Tests
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Service/CartServiceTest.php
docker compose exec php php bin/phpunit --filter nomDeLaMethode
```

Dans un terminal sans TTY (scripts, agents), ajouter `-T` : `docker compose exec -T php ...`.

Comptes de démo (après fixtures) : administrateur `admin@admin.com` / `Webdev2026`, client `client@exemple.test` / `demo1234`.

## Démarrage sous WSL

- Docker est utilisé depuis WSL (Docker Desktop avec l'intégration WSL, ou moteur Docker installé dans la distribution).
- Cloner le dépôt dans le système de fichiers WSL (chemin de type `/home/<utilisateur>/...`).
- Pour que les fichiers créés dans le conteneur appartiennent à l'utilisateur WSL, passer l'UID et le GID au build :

```bash
HOST_UID=$(id -u) HOST_GID=$(id -g) docker compose up -d --build
```

- Symfony CLI et `symfony serve` ne sont pas utilisés : le projet tourne uniquement dans Docker. PHP et Composer peuvent être installés dans WSL pour l'outillage local (PHP 8.4 minimum), sans servir l'application.

## Dépannage

| Symptôme | Cause | Solution |
|---|---|---|
| `Dependencies are missing. Try running "composer install"` (sur `bin/console`) | `vendor/` absent du dépôt (ignoré par Git) | `docker compose exec php composer install` |
| Erreur de droits sur la base `app_test` sur un volume existant | Le script d'init ne s'exécute que sur un volume vide | `docker compose exec database sh /docker-entrypoint-initdb.d/init-test-db.sh` |
| Fichiers du projet appartenant à `root` après génération par Composer | Build fait sans `HOST_UID` / `HOST_GID` | Reconstruire avec `HOST_UID=$(id -u) HOST_GID=$(id -g) docker compose up -d --build` |
| Ports 8000, 8025 ou 8080 déjà utilisés | Autre service sur l'hôte | Modifier le mapping de port dans `compose.yaml` |
| Modification de `.env` sans effet sur `DATABASE_URL` ou `MAILER_DSN` | Ces variables sont figées dans `compose.yaml` (service `php`), qui l'emporte sur `.env` | Modifier `compose.yaml` ou passer une variable d'environnement, puis `docker compose up -d` |
| Le SMTP `mailer:1025` est injoignable depuis l'hôte | Le port 1025 n'est pas publié, seul le réseau Docker y accède | Utiliser l'application (ou `docker compose exec php ...`) ; consulter <http://localhost:8025> |

## Points ouverts

- **Image Mailpit non épinglée** (`axllent/mailpit:latest`) : figer une version pour des builds reproductibles.
- **Pas d'images épinglées au patch** : `phpmyadmin:5`, `composer:2`, `ghcr.io/mlocati/php-extension-installer:latest`.
- **Pas de healthcheck sur `php` et `nginx`** : non trivial (`nginx:alpine` sans `curl`, php-fpm à configurer). À confier à `devops`.
- **`server_name localhost`** sans `default_server` : à traiter avec `framework.trusted_hosts` (audit étape 10, M1) avant toute préproduction.
- Passerelle factice active dans tous les environnements (audit étape 10, M2).

## À faire pour la préproduction

- **HSTS** : `Strict-Transport-Security "max-age=31536000; includeSubDomains" always` à ajouter dans Nginx, uniquement en HTTPS (absent en dev, HTTP).
- **`docker/preprod/compose.yaml`** (fichier séparé) : pas de phpMyAdmin ni de Mailpit exposés, pas de montage du code en écriture, secrets par variables d'environnement, TLS en frontal, `default_server` Nginx rejetant les hôtes inconnus (avec `framework.trusted_hosts`).
- Publier les ports sur l'interface strictement nécessaire (443 seulement).
