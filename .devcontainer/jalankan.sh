#!/usr/bin/env bash
# Menjalankan web Cemerlang People di port 8000 setiap Codespace dinyalakan.
set -uo pipefail
cd "$(dirname "$0")/.."
export XDEBUG_MODE=off

# Bila persiapan pertama belum selesai/gagal (paket atau database belum ada), ulangi dulu.
if [ ! -f vendor/autoload.php ] || [ ! -s database/database.sqlite ]; then
    SIAPKAN_TANPA_JALANKAN=1 bash .devcontainer/siapkan.sh
fi

# Simpan siap-pakai konfigurasi, rute, tampilan, dan komponen panel supaya tiap halaman tidak menyusunnya ulang (web jauh lebih cepat).
php artisan optimize > /dev/null 2>&1 || php artisan optimize:clear > /dev/null 2>&1
php artisan filament:optimize > /dev/null 2>&1 || true

# Hentikan server web lama. "artisan serve" (versi skrip lama) menyalakan proses anak ".../resources/server.php" yang bisa
# tertinggal memegang port 8000 dan menampilkan "Broken pipe" di web, jadi proses itu juga dihentikan.
pkill -f "[a]rtisan serve" > /dev/null 2>&1 || true
pkill -f "[r]esources/server.php" > /dev/null 2>&1 || true
sleep 1
pkill -f "[a]rtisan schedule:work" > /dev/null 2>&1 || true
# Tugas otomatis (Alpa harian, pengingat lupa absen pulang) berjalan selama Codespace menyala.
setsid nohup php artisan schedule:work > storage/logs/schedule.log 2>&1 < /dev/null &
# Server web PHP dijalankan langsung (tanpa "artisan serve") supaya catatannya ditulis ke file dan tidak pernah "Broken pipe".
# setsid: server dipisah dari proses pemanggil, supaya tidak ikut mati saat perintah start Codespaces selesai.
# OPcache menyimpan kode PHP yang sudah diterjemahkan di memori; 8 proses supaya klik-klik di panel tidak antre.
(cd public && PHP_CLI_SERVER_WORKERS=8 setsid nohup php -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.memory_consumption=256 -d opcache.max_accelerated_files=40000 -d realpath_cache_size=4096K -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php > ../storage/logs/serve.log 2>&1 < /dev/null &)

for _ in $(seq 1 60); do
    if curl -fs -o /dev/null http://127.0.0.1:8000/up 2> /dev/null; then
        echo "Cemerlang People sudah berjalan di port 8000."
        break
    fi
    sleep 1
done

# Supaya aplikasi Android bisa terhubung, alamat port harus "Public". Bila gagal, ubah manual di tab PORTS.
if [ -n "${CODESPACE_NAME:-}" ] && command -v gh > /dev/null; then
    gh codespace ports visibility 8000:public -c "$CODESPACE_NAME" > /dev/null 2>&1 || true
fi
