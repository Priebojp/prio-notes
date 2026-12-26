#!/usr/bin/env bash
# Deploys the app on Laravel Forge (standard, non zero-downtime site).
#
# Forge deploy script (Site → Deployments → Deploy script):
#
#   cd /home/forge/notes.prieboj.sk
#   git pull origin $FORGE_SITE_BRANCH
#   bash deploy/forge-deploy.sh
#
# Forge exports FORGE_PHP / FORGE_COMPOSER / FORGE_PHP_FPM to this script.
set -euo pipefail

PHP=${FORGE_PHP:-php}
COMPOSER=${FORGE_COMPOSER:-composer}

cd "$(dirname "$0")/.."

# One-time move: the app used to live in server/. Git moved the tracked files;
# what git does not track (.env, uploaded files) is carried over here. This
# block does nothing once server/ is gone and can then be deleted.
if [ -d server ]; then
    if [ ! -e .env ] && [ -f server/.env ]; then
        # -L: server/.env may be a link to an .env that Forge wrote elsewhere
        cp -L server/.env .env
        echo 'Moved server/.env to .env'
    fi
    if [ -d server/storage/app ]; then
        cp -an server/storage/app/. storage/app/
        echo 'Copied server/storage/app into storage/app'
    fi
    echo 'The old server/ folder is no longer used. After checking the site, remove it: rm -rf server'
fi

$COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci --no-audit --no-fund
npm run build

$PHP artisan migrate --force
$PHP artisan optimize
$PHP artisan queue:restart

if [ -n "${FORGE_PHP_FPM:-}" ]; then
    ( flock -w 10 9 || exit 1
      echo 'Restarting FPM...'; sudo -S service "$FORGE_PHP_FPM" reload ) 9>/tmp/fpmlock
fi
