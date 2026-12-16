#!/bin/sh
# Entrypoint php de préproduction : attend la base, joue les migrations, charge (une seule fois) les données de démo.
set -eu

cd /var/www/html

# Exécute une requête scalaire via PDO (DATABASE_URL de l'environnement, sans dépendre du kernel Symfony).
db_scalar() {
    php -r '
        $u = parse_url(getenv("DATABASE_URL"));
        $pdo = new PDO(sprintf("mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4", $u["host"], $u["port"] ?? 3306, ltrim($u["path"], "/")),
            urldecode($u["user"]), urldecode($u["pass"] ?? ""));
        echo $pdo->query($argv[1])->fetchColumn();
    ' "$1"
}

if [ "${1:-}" = "php-fpm" ]; then
    echo "[entrypoint] attente de la base de données..."
    tries=0
    until db_scalar 'SELECT 1' >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "[entrypoint] base injoignable après 60 tentatives" >&2
            exit 1
        fi
        sleep 2
    done

    echo "[entrypoint] migrations..."
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    # Données de démo : uniquement si demandé ET si la base est vide (jamais d'écrasement à un redéploiement).
    if [ "${LOAD_DEMO_DATA:-0}" = "1" ]; then
        existing=$(db_scalar 'SELECT (SELECT COUNT(*) FROM product) + (SELECT COUNT(*) FROM `user`)')
        if [ "$existing" = "0" ]; then
            echo "[entrypoint] base vide : chargement des données de démo..."
            php bin/console doctrine:fixtures:load --no-interaction
        else
            echo "[entrypoint] données déjà présentes ($existing lignes) : démo non rechargée."
        fi
    fi
fi

exec "$@"
