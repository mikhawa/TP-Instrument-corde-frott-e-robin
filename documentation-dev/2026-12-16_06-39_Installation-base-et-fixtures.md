# Installation de la base de données et des fixtures de démo

- **Date** : 2026-12-16 06:39
- **Branche** : goToPreproduct

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | migrations, chargement des fixtures, contrôle, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `documentation-dev/2026-12-16_06-39_Installation-base-et-fixtures.md` — créé

## Résumé des changements

- Base `app` déjà créée par le conteneur `database`, mais vide (0 migration exécutée).
- `doctrine:migrations:migrate -n` : 8 migrations exécutées (jusqu'à `Version20261214110239`) ; `doctrine:schema:validate` : schéma en phase avec le mapping.
- `doctrine:fixtures:load -n` (`AppFixtures` / `AppStory`, Foundry) : 5 utilisateurs, 15 produits, 5 adresses, 6 commandes, 10 lignes de commande, 23 mouvements de stock, 4 messages de contact.
- `/`, `/catalogue`, `/connexion` répondent en 200 ; 21 fichiers dans `public/uploads/products/`.

## Raison

Demande de l'utilisateur : installer la base de données et les données de démo sur la stack de dev.

## Vérification

Sans objet (aucun code modifié). Modifications locales non commitées de `composer.json`, `composer.lock` et `config/reference.php` présentes avant l'action, non touchées.

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: fiche d'installation de la base et des fixtures de démo
```
