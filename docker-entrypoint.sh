#!/bin/bash
set -e

cd /var/www/html

# Dépendances PHP (bind mount en dev : vendor/ peut être absent)
if [ ! -f vendor/autoload.php ]; then
    echo "[entrypoint] Installation des dépendances Composer..."
    composer install --no-interaction --prefer-dist
fi

# Répertoires inscriptibles par Apache
mkdir -p public/uploads storage/framework/{cache,sessions,views} storage/logs storage/app/{public,private} bootstrap/cache
chown -R www-data:www-data public/uploads storage bootstrap/cache
chmod -R 777 public/uploads
chmod -R 775 storage bootstrap/cache

# Attendre la base de données puis appliquer les migrations
echo "[entrypoint] Attente de la base de données..."
for i in $(seq 1 30); do
    # db:monitor ouvre une connexion ; db:show exige l'extension intl (absente) et échouait
    # toujours, ce qui faisait attendre 60 s à chaque démarrage.
    if php artisan db:monitor >/dev/null 2>&1; then
        break
    fi
    sleep 2
done

echo "[entrypoint] Exécution des migrations..."
php artisan migrate --force
echo "[entrypoint] Migrations terminées."

if [ "${APP_ENV:-production}" = "production" ]; then
    case "${APP_DEBUG:-false}" in
        true|1|on|yes)
            echo "[entrypoint] ATTENTION : APP_DEBUG est activé en production : les erreurs exposent du code et des secrets. Passez APP_DEBUG=false." >&2
            ;;
    esac
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
else
    php artisan optimize:clear >/dev/null
fi

# Planificateur Laravel (purge des espaces, archivage des logs, suppressions de comptes)
# Les variables d'environnement sont exportées pour cron.
{
    printenv | grep -E '^(APP_|DB_|MAIL_|SMTP_|JWT_|CARD_|EXPO_|SESSION_|CACHE_|QUEUE_|LOG_|BROADCAST_|REVERB_)' | sed 's/^\(.*\)$/\1/'
    echo ""
    echo "* * * * * cd /var/www/html && /usr/local/bin/php artisan schedule:run >> /var/log/scores-scheduler.log 2>&1"
} > /tmp/scores-cron
touch /var/log/scores-scheduler.log
chown www-data:www-data /var/log/scores-scheduler.log
crontab -u www-data /tmp/scores-cron
rm -f /tmp/scores-cron
service cron start
echo "[entrypoint] Cron démarré (planificateur Laravel chaque minute)."

exec apache2-foreground
