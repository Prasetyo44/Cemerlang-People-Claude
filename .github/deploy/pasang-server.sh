#!/usr/bin/env bash
# Memasang/memperbarui Cemerlang People di VPS Ubuntu 24.04. Dijalankan otomatis oleh GitHub Actions sebagai root.
# Pemakaian: pasang-server.sh <file-rilis.tar.gz> <id-rilis> <domain> [reset-data: true|false]
# Aman dijalankan berulang: paket hanya dipasang sekali, data (.env, database, file unggahan) disimpan di /var/www/cemerlang/shared.
set -euo pipefail

ARCHIVE="$1"
RELEASE="$2"
DOMAIN="$3"
RESET_DATA="${4:-false}"
APP=/var/www/cemerlang
SHARED="$APP/shared"
RELEASE_DIR="$APP/releases/$RELEASE"
export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1

echo "==> Paket server"
# Server kecil (RAM < 2 GB) diberi swap 2 GB supaya pemasangan paket tidak kehabisan memori.
if [ ! -f /swapfile ] && [ "$(awk '/MemTotal/ {print $2}' /proc/meminfo)" -lt 2000000 ]; then
    fallocate -l 2G /swapfile
    chmod 600 /swapfile
    mkswap /swapfile > /dev/null
    swapon /swapfile
    echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

if ! command -v php8.3 > /dev/null || ! command -v nginx > /dev/null || ! command -v composer > /dev/null; then
    apt-get update -qq
    apt-get install -y -qq nginx composer unzip certbot python3-certbot-nginx \
        php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-intl php8.3-zip php8.3-gd php8.3-mbstring php8.3-xml php8.3-curl php8.3-bcmath > /dev/null
fi

cat > /etc/php/8.3/fpm/conf.d/99-cemerlang.ini <<'INI'
upload_max_filesize = 10M
post_max_size = 25M
memory_limit = 256M
INI

# Image Ubuntu di Oracle Cloud memblokir port 80/443 lewat iptables; buka keduanya.
if [ -f /etc/iptables/rules.v4 ] && command -v iptables > /dev/null; then
    for port in 80 443; do
        iptables -C INPUT -p tcp --dport "$port" -j ACCEPT 2> /dev/null || iptables -I INPUT -p tcp --dport "$port" -j ACCEPT
    done
    iptables-save > /etc/iptables/rules.v4
elif command -v ufw > /dev/null; then
    ufw allow OpenSSH > /dev/null
    ufw allow 'Nginx Full' > /dev/null
    ufw --force enable > /dev/null
fi

echo "==> Rilis $RELEASE"
mkdir -p "$APP/releases" "$SHARED/database"
rm -rf "$RELEASE_DIR"
mkdir -p "$RELEASE_DIR"
tar -xzf "$ARCHIVE" -C "$RELEASE_DIR"

if [ ! -d "$SHARED/storage" ]; then
    cp -r "$RELEASE_DIR/storage" "$SHARED/storage"
fi
rm -rf "$RELEASE_DIR/storage"
ln -s "$SHARED/storage" "$RELEASE_DIR/storage"

touch "$SHARED/database/database.sqlite"

if [ ! -f "$SHARED/.env" ]; then
    cp "$RELEASE_DIR/.env.example" "$SHARED/.env"
fi
ln -sfn "$SHARED/.env" "$RELEASE_DIR/.env"

set_env() {
    if grep -q "^$1=" "$SHARED/.env"; then
        sed -i "s#^$1=.*#$1=$2#" "$SHARED/.env"
    else
        echo "$1=$2" >> "$SHARED/.env"
    fi
}

set_env APP_ENV staging
set_env APP_DEBUG false
set_env DB_CONNECTION sqlite
set_env DB_DATABASE "$SHARED/database/database.sqlite"
set_env QUEUE_CONNECTION sync
set_env LOG_LEVEL warning

cd "$RELEASE_DIR"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet

if ! grep -q '^APP_KEY=base64:' "$SHARED/.env"; then
    php artisan key:generate --force
fi

echo "==> Database"
if [ "$RESET_DATA" = "true" ]; then
    php artisan migrate:fresh --seed --force
else
    php artisan migrate --force
    if [ "$(php artisan tinker --execute 'echo App\Models\User::query()->count();' 2> /dev/null | tail -n 1)" = "0" ]; then
        php artisan db:seed --force
    fi
fi

php artisan storage:link --force > /dev/null 2>&1 || true

echo "==> Web server untuk $DOMAIN"
cat > /etc/nginx/sites-available/cemerlang <<NGINX
server {
    listen 80;
    server_name $DOMAIN;
    root $APP/current/public;
    index index.php;
    client_max_body_size 25M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
NGINX
ln -sfn /etc/nginx/sites-available/cemerlang /etc/nginx/sites-enabled/cemerlang
rm -f /etc/nginx/sites-enabled/default
nginx -t

service php8.3-fpm restart > /dev/null
service nginx reload > /dev/null 2>&1 || service nginx start > /dev/null

if [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
    certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email --redirect \
        || echo "::warning::Sertifikat https belum berhasil dibuat. Web tetap bisa dibuka lewat http, tapi aplikasi Android butuh https."
else
    certbot install --nginx --cert-name "$DOMAIN" --redirect --non-interactive > /dev/null 2>&1 || true
fi
service nginx reload > /dev/null

echo "==> Mengaktifkan rilis"
cd "$RELEASE_DIR"
if [ -d "/etc/letsencrypt/live/$DOMAIN" ]; then
    set_env APP_URL "https://$DOMAIN"
    set_env SESSION_SECURE_COOKIE true
else
    set_env APP_URL "http://$DOMAIN"
    set_env SESSION_SECURE_COOKIE false
fi
php artisan optimize > /dev/null
chown -R www-data:www-data "$SHARED" "$RELEASE_DIR/bootstrap/cache"
ln -sfn "$RELEASE_DIR" "$APP/current"

# Tugas otomatis Laravel (Alpa harian, pengingat lupa absen pulang) dijalankan cron tiap menit.
echo "* * * * * www-data cd $APP/current && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/cemerlang
chmod 644 /etc/cron.d/cemerlang
service php8.3-fpm reload > /dev/null

ls -1dt "$APP"/releases/* | tail -n +4 | xargs -r rm -rf
rm -f "$ARCHIVE"

echo "==> Selesai: $(grep '^APP_URL=' "$SHARED/.env" | cut -d= -f2)"
