# TP-WEB2026-Symfony-With-Claude

Création d'un site d'e-commerce factice sur les instruments de musique pour les 2 classes de Webdev 2026.

## Accès rapides (dev)

| Service              | URL                     |
| -------------------- | ----------------------- |
| Site Symfony (Nginx) | <http://localhost:8000> |
| phpMyAdmin           | <http://localhost:8080> |
| Mailpit (emails)     | <http://localhost:8025> |

## Dates de migration
- 2026-12-25
- 


## Commandes Docker principales

```bash
docker compose up -d --build     # construire et démarrer la stack


docker compose down              # arrêter et supprimer les conteneurs (la base est conservée)

docker compose exec php bash     # ouvrir un shell dans le conteneur php

# base de test (une fois ; droits accordés par docker/mariadb/init-test-db.sh)
docker compose exec database sh /docker-entrypoint-initdb.d/init-test-db.sh   # volume existant uniquement
docker compose exec php php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate --env=test -n

```

## Documentation technique

- [Vue d'ensemble de l'architecture](docs/architecture/overview.md) : stack, découpage du code, flux principaux, workflow de commande
- [Schéma de la base de données](docs/architecture/database-schema.md) et [décisions d'architecture](docs/architecture/decisions/)
- [Environnement Docker de dev](docs/devops/docker-setup.md) : services, volumes, variables d'environnement, dépannage WSL
- [Intégration continue GitHub Actions](docs/devops/github-actions.md) : lint, PHPStan, PHP-CS-Fixer, migrations et PHPUnit sur MariaDB éphémère
- [Préproduction Dokploy](docs/devops/vps-preprod.md) : compose `docker/preprod/compose.yaml`, variables, domaines HTTPS, données de démo, exploitation

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :

Instruments à cordes frottées

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une famille d'instruments de musique : les instruments à cordes frottées (comme le violon). Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis en dans des langues étrangères (anglais)

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** :

En `WSL` sous Windows 11, utilisation d'images Docker

5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).

- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (GitHub CI) | La production se fera dans un second temps.
