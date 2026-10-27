#!/usr/bin/env bash
# Menyiapkan server uji coba di GitHub Codespaces: ekstensi PHP, paket, database SQLite berisi data contoh.
# Data di sini hanya contoh. Jangan pernah memasukkan data karyawan asli ke Codespaces.
set -euo pipefail
cd "$(dirname "$0")/.."

if ! php -m | grep -qi '^intl$' || ! php -m | grep -qi '^zip$' || ! php -m | grep -qi '^gd$'; then
    sudo apt-get update -qq
    sudo apt-get install -y -qq libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev > /dev/null
    sudo docker-php-ext-configure gd --with-jpeg --with-freetype > /dev/null
    sudo docker-php-ext-install -j"$(nproc)" intl zip gd bcmath > /dev/null
fi

composer install --no-interaction --no-progress --prefer-dist

if [ ! -f .env ]; then
    cp .env.example .env
    php artisan key:generate --force
fi

set_env() {
    if grep -q "^$1=" .env; then
        sed -i "s#^$1=.*#$1=$2#" .env
    else
        echo "$1=$2" >> .env
    fi
}

if [ -n "${CODESPACE_NAME:-}" ]; then
    set_env APP_URL "https://${CODESPACE_NAME}-8000.${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-app.github.dev}"
fi
set_env APP_ENV local
set_env APP_DEBUG false
set_env QUEUE_CONNECTION sync
set_env TRUSTED_PROXIES '*'

touch database/database.sqlite
php artisan migrate:fresh --seed --force
php artisan storage:link --force > /dev/null 2>&1 || true
php artisan optimize:clear > /dev/null
