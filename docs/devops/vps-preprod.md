# Préproduction sur Dokploy (Docker Compose)

Site de préproduction : <https://robin.cf2m.tech/>, emails capturés : <https://mail.robin.cf2m.tech/> (protégé par mot de passe).
Préparé sans accès au serveur : les fichiers ont été validés en local (voir « Validation effectuée »), le déploiement lui-même reste à faire sur Dokploy.

Voir aussi : [Docker de dev](docker-setup.md), [CI GitHub Actions](github-actions.md).

> Prérequis de procédure : le déploiement ne doit intervenir qu'après un passage de l'agent `auditeur-securite` (règle du projet).

## Fichiers

| Fichier | Rôle |
|---|---|
| `docker/preprod/compose.yaml` | Stack autonome pointée par Dokploy : `nginx`, `php`, `database`, `mailer` + tâche unique `volumes-init`. Dans un sous-dossier **exprès** (voir « Fichier `.env` de Dokploy ») |
| `docker/preprod/Dockerfile` | Multi-étapes : `base` (php:8.5-fpm + extensions), `build` (Composer `--no-dev`, AssetMapper, cache), cibles `php` et `nginx` |
| `docker/preprod/php.ini` | PHP de prod (opcache sans revalidation, `display_errors` off) |
| `docker/preprod/entrypoint.sh` | Attente base, migrations, chargement conditionnel de la démo, puis php-fpm |
| `docker/preprod/nginx.conf` | nginx de préprod : en-têtes de sécurité + HSTS, statiques, FastCGI vers `tp-cordes-php:9000`, fichiers cachés refusés, `/uploads/` limité aux images, journal sans query string |
| `.env.preprod.dist` | Modèle des variables (sans secret) à recopier dans l'onglet Environment de Dokploy |
| `.dockerignore` | Exclut `vendor`, `var`, `.env.local*`, `.env.dev`, `docker/preprod/.env`, uploads, tests, docs… du contexte de build |

Le Dockerfile et le `compose.yaml` de dev ne sont pas modifiés.

## Choix techniques

- **Séparation nginx / php-fpm conservée**, sans Node.js. L'image `nginx` embarque `public/` (assets compilés par `asset-map:compile`, `bundles/`) ; l'image `php` embarque le code, `vendor` (`composer install --no-dev --optimize-autoloader --classmap-authoritative`), le cache Symfony chauffé et `fixtures/`.
- **Variables d'environnement réelles, pas de `composer dump-env`** : toute la configuration vient de Dokploy (`.env` ne sert que de valeurs par défaut non sensibles ; les variables réelles l'emportent). Un `dump-env` figerait des valeurs dans l'image et obligerait à reconstruire pour changer un mot de passe.
- **Données de démo en préproduction** : `doctrine/doctrine-fixtures-bundle` et `zenstruck/foundry` passent de `require-dev` à `require` (`composer.json`, `composer.lock`), activés aussi en `prod` dans `config/bundles.php`, avec la même configuration Foundry que dev/test (`config/packages/zenstruck_foundry.yaml`, `when@prod: *dev`). Alternative écartée : garder les dépendances de dev dans l'image (`composer install` sans `--no-dev`) : image plus lourde, outils de dev (maker, profiler) présents inutilement. Conséquence : ces deux paquets (et Faker) sont aussi installés en production réelle ; si une vraie production est un jour créée, la retirer de `require` ou désactiver le bundle.
- **Messenger** : aucun message n'est routé en asynchrone (emails synchrones, seuls `ChatMessage` / `SmsMessage` du Notifier sont routés vers `async`, jamais émis). La table `messenger_messages` est de toute façon créée par la migration `Version20261202093420`. Aucun worker nécessaire.
- **Journaux** : Monolog en production écrit en JSON sur `php://stderr` (visible dans les logs Dokploy). Les dépréciations (Liip, Doctrine) y apparaissent au niveau INFO : sans gravité.
- **Sessions et cache** : sessions PHP natives et caches Symfony dans `var/` du conteneur, volontairement non persistants : un redéploiement déconnecte les utilisateurs et remet à zéro les compteurs de limitation (connexion, contact). Les uploads et miniatures, eux, sont dans des volumes.
- **Droits** : le code est en `root:root` (lecture seule pour php-fpm) ; `www-data` n'écrit que dans `var/`, `public/uploads` et `public/media`. `php.ini-production` officiel est installé, puis surchargé par `docker/preprod/php.ini`.
- **Utilisateur non-root** : php-fpm tourne sous `www-data` (uid 33). La tâche `volumes-init` (busybox, root, exécutée une fois avant php et nginx) fixe les droits des volumes `uploads` et `media` : sans elle, si nginx crée le volume avant php, il appartient à root et la génération des miniatures Liip échoue (500).

## Réseau, proxys et HTTPS

```
navigateur ──HTTPS──► Traefik (Let's Encrypt) ──HTTP──► nginx:80 ──FastCGI──► tp-cordes-php:9000 ──► tp-cordes-db:3306
                                              └──────► mailer:8025 (mail.robin.cf2m.tech)
```

- **Aucun port publié** sur l'hôte (`expose` seulement) et **aucun réseau externe** dans le compose. Le routage Traefik repose sur l'option **Isolated Deployment** de Dokploy (onglet Advanced / General de l'application Compose), **OBLIGATOIRE** : Dokploy crée alors un réseau propre au projet et y rattache Traefik, qui joint `nginx:80` et `mailer:8025` sans qu'aucun autre projet du serveur puisse atteindre ces services. Sans cette option, Traefik ne peut pas joindre nginx (le site répond 404 / 502).
- **Pourquoi pas `dokploy-network`** (audit H-1) : ce réseau est partagé par tous les projets du serveur de formation. Y rattacher `nginx` et `mailer` exposerait leurs noms DNS (`php`, `nginx`, `mailer` sont des noms courants : un autre projet pourrait capter le FastCGI de nginx), permettrait à n'importe quel conteneur d'appeler `nginx:80` en contournant Traefik avec de faux `X-Forwarded-*` (et donc les limiteurs de débit), et d'envoyer des emails par le SMTP 1025 de Mailpit.
- **Défense en profondeur** : `php`, `database` et `mailer` portent un alias réseau unique (`tp-cordes-php`, `tp-cordes-db`, `tp-cordes-mailer`), utilisé dans `fastcgi_pass`, `DATABASE_URL` et `MAILER_DSN`. Si Dokploy signale un conflit avec ces blocs `networks:` par service, les retirer (et revenir aux noms `php`, `database`, `mailer`) est acceptable **seulement** si Isolated Deployment est actif.
- **Pas de labels Traefik dans le fichier** : les domaines se déclarent dans l'interface Dokploy, qui ajoute les labels.
- `X-Forwarded-Proto` / `-Host` / `-For` envoyés par Traefik traversent nginx sans modification (variables `HTTP_X_FORWARDED_*` de `fastcgi_params`). Pour PHP, `REMOTE_ADDR` est l'adresse du conteneur nginx : `TRUSTED_PROXIES=PRIVATE_SUBNETS` (constante Symfony : plages privées) la déclare de confiance. Sans cela, Symfony ignorerait les en-têtes, générerait des URL en `http://`, et le cookie de session `secure` serait incohérent. Cette confiance n'est sûre que parce que le réseau du projet est isolé (seul Traefik atteint nginx). **À vérifier sur le serveur** : que Traefik écrase les `X-Forwarded-*` envoyés par le client (`forwardedHeaders.insecure` à `false`, défaut) et, si Cloudflare est placé devant, que Traefik fait confiance à ses IP (`trustedIPs`), faute de quoi l'IP cliente vue par les limiteurs est celle de Cloudflare. Vérifié en local : avec `X-Forwarded-Proto: https`, les redirections sont en `https://robin.cf2m.tech/...`.
- **HSTS** (`max-age=31536000`, sans `includeSubDomains` ni `preload`, prudence) ajouté dans `docker/preprod/nginx.conf`, au niveau `server`. La redirection HTTP vers HTTPS est assurée par Traefik / Dokploy (option HTTPS du domaine).
- `TRUSTED_HOSTS=^robin\.cf2m\.tech$` est **fixé dans le compose** (non réglable depuis Dokploy) : toute autre valeur de `Host` reçoit un 400 (vérifié). Mailpit est sur un autre sous-domaine servi directement par Traefik, non concerné.

## Variables d'environnement (Dokploy > onglet Environment)

Recopier `.env.preprod.dist` et remplacer les `<...>`. Générer chaque secret :

```bash
openssl rand -hex 32   # APP_SECRET
openssl rand -hex 24   # DB_PASSWORD, DB_ROOT_PASSWORD
openssl rand -hex 16   # MAILPIT_PASSWORD
```

Les valeurs hexadécimales évitent tout caractère à échapper (URL de base, `MP_UI_AUTH`). `docker/preprod/compose.yaml` refuse de démarrer si `APP_SECRET`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `MAILPIT_USER` ou `MAILPIT_PASSWORD` sont absents. Ne jamais commiter de valeur réelle (`/.env.preprod` est dans `.gitignore`).

| Variable | Valeur | Remarque |
|---|---|---|
| `APP_SECRET` | aléatoire (64 hex) | Signe les `LiveProp`, les URL Liip, les jetons : le secret de `.env.dev` est public (audit M1) |
| `TRUSTED_PROXIES` | `PRIVATE_SUBNETS` | Défaut dans le compose |
| `DEFAULT_URI` | `https://robin.cf2m.tech` | URL des liens dans les emails / commandes CLI |
| `DB_NAME`, `DB_USER` | `app` | Défauts |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | aléatoires | MariaDB non exposée |
| `MAILPIT_USER`, `MAILPIT_PASSWORD` | au choix | Authentification HTTP basique de l'interface (`MP_UI_AUTH`, vérifié sur Mailpit v1.35.1) |
| `MATOMO_URL`, `MATOMO_SITE_ID` | `https://matomo.cf2m.tech/`, `3` | Facultatif (défauts du compose) : suivi d'audience sur toutes les pages, back-office compris ; vides = désactivé. Voir `src/Analytics/MatomoConfig.php` |
| `LOAD_DEMO_DATA` | `1` | Charge la démo au démarrage **si la base est vide** |

`APP_ENV=prod`, `APP_DEBUG=0`, `TRUSTED_HOSTS`, `DATABASE_URL`, `MAILER_DSN=smtp://tp-cordes-mailer:1025`, `LOCK_DSN`, `MESSENGER_TRANSPORT_DSN` et `APP_SHARE_DIR` sont fixés par le compose.

### Fichier `.env` de Dokploy (audit H-2)

Pour une application Compose, Dokploy écrit les variables de l'onglet Environment dans un fichier `.env` **à côté du fichier compose**. C'est pourquoi le compose est dans `docker/preprod/` : un compose à la racine aurait fait écraser le `.env` versionné (perte de `LOCK_DSN`, donc 500 sur le limiteur de connexion) et copier les secrets dans l'image (`COPY . .`). Ici, `docker/preprod/.env` est exclu du contexte de build (`.dockerignore`) et ignoré par git ; le `.env` racine du dépôt reste intact. Contrôle après déploiement : `docker exec <conteneur-php> sh -c 'grep -c PASSWORD .env'` doit afficher `0`.

## Déploiement pas à pas

1. **DNS** : créer deux enregistrements `A` (et `AAAA` si IPv6) vers l'IP du serveur Dokploy : `robin.cf2m.tech` et `mail.robin.cf2m.tech`.
2. **Dokploy** : Project > Create Service > **Compose**. Provider **GitHub** (ou Git), dépôt du projet, branche voulue, **Compose Type : Docker Compose**, **Compose Path : `./docker/preprod/compose.yaml`**. Activer **Isolated Deployment** (onglet Advanced) **avant** le premier déploiement.
3. **Environment** : coller les variables (section précédente).
4. **Domains** (onglet Domains de l'application Compose), un domaine par service :
   - `robin.cf2m.tech`, service **`nginx`**, port **80**, HTTPS activé, certificat **Let's Encrypt**.
   - `mail.robin.cf2m.tech`, service **`mailer`**, port **8025**, HTTPS activé, Let's Encrypt.
5. **Deploy**. Le premier démarrage construit les images (plusieurs minutes), puis l'entrypoint de `php` attend la base, joue les migrations et charge la démo (base vide + `LOAD_DEMO_DATA=1`). Le service `php` n'est « healthy » qu'ensuite (délai de grâce 180 s) ; nginx démarre après.
6. **Contrôles** : `docker exec <conteneur-php> printenv TRUSTED_HOSTS` (doit afficher `^robin\.cf2m\.tech$`), `grep -c PASSWORD .env` (0, voir plus haut), `https://robin.cf2m.tech/` (catalogue avec photos), connexion, `https://mail.robin.cf2m.tech/` (demande d'identifiants), logs `php` (`[entrypoint] ...`).
7. Après l'émission du certificat, vérifier l'en-tête `Strict-Transport-Security` et l'absence d'alerte de contenu mixte.

Les redéploiements suivants rejouent les migrations (aucune si à jour) et **ne rechargent pas la démo** : la base n'est plus vide.

## Données de démo

- Chargement automatique : `LOAD_DEMO_DATA=1` et aucune ligne dans `product` ni `user`. Les photos sont copiées de `fixtures/images/` vers `public/uploads/products/` (volume `uploads`).
- **Recharger la démo à la main** (**destructif : purge toutes les tables**, y compris les comptes créés pendant les tests) :

  ```bash
  docker exec -it <conteneur-php> php bin/console doctrine:fixtures:load --no-interaction
  ```

  Le nom du conteneur s'obtient dans Dokploy (onglet Docker / Terminal du service `php`) ou par `docker ps | grep php`.
- **Ne jamais lancer `foundry:load-fixtures` ni `doctrine:fixtures:load` sur une base vivante** (commandes et commandes de test comprises) : elles purgent toutes les tables sans confirmation en `--no-interaction`. L'entrypoint ne charge la démo que sur base vide ; pour réinitialiser, sauvegarder d'abord.
- Comptes de démo (risque H1 accepté par l'utilisateur) : administrateur **`admin@admin.com` / `Webdev2026`**, client **`client@exemple.test` / `demo1234`**. Ils sont **publics** (présents dans le dépôt) : toute personne connaissant l'URL peut se connecter en administrateur. À supprimer ou changer avant toute exposition à de vrais utilisateurs.

## Exploitation

- **Sauvegarde de la base** :

  ```bash
  docker exec <conteneur-database> sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction app' > sauvegarde-$(date +%F).sql
  ```

  Restauration : `docker exec -i <conteneur-database> sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" app' < sauvegarde.sql`. Les photos sont dans le volume `uploads` (à sauvegarder avec la fonction Volume Backups de Dokploy ou `docker cp`).
- **Vider le cache des miniatures** (après changement des filtres Liip ou des images) : `docker exec <conteneur-php> php bin/console liip:imagine:cache:remove`.
- **Logs** : onglet Logs de Dokploy (JSON sur stderr).
- **Supprimer les volumes = perdre les données** : ne jamais cocher « supprimer les volumes » lors de la suppression de l'application sans sauvegarde.

## Risques acceptés et points d'attention

- **H1** : comptes de démo publics (voir ci-dessus).
- **M2** : la passerelle de paiement factice est active (site bac à sable) et l'inscription n'est pas filtrée : n'importe qui peut passer des commandes de démonstration et vider le stock ; les emails ne partent jamais vers l'extérieur (Mailpit capture tout), ce qui limite le risque d'abus. Recharger la démo pour réinitialiser.
- **Mailpit** : les emails (dont les liens de réinitialisation de mot de passe) sont lisibles par quiconque possède `MAILPIT_PASSWORD` : ne pas le diffuser. Il n'y a pas de SMTP exposé (port 1025 interne).
- Limitation de débit et sessions non persistants entre redéploiements (voir Choix techniques).
- IP cliente : Traefik ajoute l'IP réelle à `X-Forwarded-For` ; Symfony retient la dernière adresse non fiable, un `X-Forwarded-For` falsifié par le client reste donc ignoré tant que Traefik est le seul point d'entrée.
- Images épinglées : `php:8.5-fpm`, `nginx:1.28-alpine`, `mariadb:11.4`, `axllent/mailpit:v1.35.1`, `busybox:1.37`, `composer:2.11`, `mlocati/php-extension-installer:2` (réduit l'écart B4 ; les tags `php:8.5-fpm` et `mariadb:11.4` suivent les correctifs mineurs, volontairement).

## Validation effectuée (en local, hors Dokploy)

Stack lancée sous le projet `tp-preprod-test` (`docker compose -p tp-preprod-test -f docker/preprod/compose.yaml -f <override local>`, port 127.0.0.1 publié par un fichier hors dépôt ; un `.env` contenant les secrets a été placé à côté du compose pour simuler Dokploy), puis supprimée (`down -v`). Vérifié : build des deux images ; 4 conteneurs sains ; 8 migrations ; démo chargée (15 produits, 5 utilisateurs) ; relance de `php` sans rechargement de la démo ; `/`, `/catalogue`, `/connexion` en 200 ; `Host` inconnu en 400 ; en-têtes HSTS, `X-Frame-Options`, CSP `frame-ancestors`, cookie `secure` ; redirections en `https://` avec `X-Forwarded-Proto` ; assets `/assets/*` (cache 1 an) ; miniature Liip générée puis servie par nginx ; connexion `admin@admin.com`, `/mon-compte` et `/admin` en 200 ; email de test reçu dans Mailpit, interface en 401 sans identifiants ; php-fpm sous `www-data` ; `grep -c PASSWORD .env` = 0 dans l'image ; code en `root`, écriture possible seulement dans `var/` et les volumes ; connexion refusée pour `root` par le réseau ; `/.env` et `/.git/config` en 403, `/uploads/*.php` en 404 ; journal nginx sans query string.

**Reste à vérifier sur Dokploy** : que l'option Isolated Deployment accepte les blocs `networks:` par service (alias), que Traefik joint nginx et mailer, la valeur de `TRUSTED_PROXIES` face à Traefik / Cloudflare (IP cliente), émission des certificats Let's Encrypt (DNS propagé), HSTS et redirection HTTP vers HTTPS effectifs, joignabilité de `mail.robin.cf2m.tech`, durée du premier build sur le serveur, rendu navigateur.
