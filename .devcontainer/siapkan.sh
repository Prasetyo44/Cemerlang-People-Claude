#!/usr/bin/env bash
# Menyiapkan server uji coba di GitHub Codespaces: ekstensi PHP, paket, database SQLite berisi data contoh.
# Data di sini hanya contoh. Jangan pernah memasukkan data karyawan asli ke Codespaces.
set -euo pipefail
cd "$(dirname "$0")/.."
export XDEBUG_MODE=off

# Simpan semua keluaran ke log, supaya bila ada yang gagal penyebabnya bisa dilihat.
mkdir -p storage/logs
exec > >(tee -a storage/logs/siapkan.log) 2>&1
echo "== Persiapan Cemerlang People $(date) =="

has_extension() {
    php -m 2> /dev/null | grep -qix "$1"
}

if ! has_extension intl || ! has_extension zip || ! has_extension gd || ! has_extension bcmath; then
    echo "-- Memasang ekstensi PHP (intl, zip, gd, bcmath)..."
    # Daftar paket Yarn bawaan image sering bermasalah kuncinya dan tidak dipakai di sini.
    sudo rm -f /etc/apt/sources.list.d/yarn.list
    sudo apt-get update -qq || echo "Peringatan: apt-get update tidak sempurna, lanjut memasang paket."
    sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev > /dev/null
    # sudo membuang variabel lingkungan; PHP_INI_DIR wajib ada agar ekstensi bisa diaktifkan.
    php_sudo=(sudo env "PHP_INI_DIR=${PHP_INI_DIR:-/usr/local/etc/php}" XDEBUG_MODE=off)
    "${php_sudo[@]}" docker-php-ext-configure gd --with-jpeg --with-freetype > /dev/null
    "${php_sudo[@]}" docker-php-ext-install -j"$(nproc)" intl zip gd bcmath > /dev/null
fi

for extension in intl zip gd bcmath; do
    if ! has_extension "$extension"; then
        echo "GAGAL: ekstensi PHP $extension belum terpasang. Kirim screenshot terminal ini ke Claude."
        exit 1
    fi
done

echo "-- Memasang paket aplikasi (composer)..."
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

echo "-- Membuat database berisi data contoh..."
touch database/database.sqlite
php artisan migrate:fresh --seed --force
php artisan storage:link --force > /dev/null 2>&1 || true
php artisan optimize:clear > /dev/null
echo "== Persiapan selesai. =="
