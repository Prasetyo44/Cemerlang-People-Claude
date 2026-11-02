#!/usr/bin/env bash
# Menjalankan web Cemerlang People di port 8000 setiap Codespace dinyalakan.
set -uo pipefail
cd "$(dirname "$0")/.."
export XDEBUG_MODE=off

# Bila persiapan pertama belum selesai/gagal (paket atau database belum ada), ulangi dulu.
if [ ! -f vendor/autoload.php ] || [ ! -s database/database.sqlite ]; then
    bash .devcontainer/siapkan.sh
fi

pkill -f "[a]rtisan serve" > /dev/null 2>&1 || true
# "artisan serve" menjalankan proses anak (server.php) yang tidak ikut mati; tanpa ini server lama tetap memegang
# port 8000 dan menampilkan "Broken pipe" di web.
pkill -f "[F]oundation/resources/server.php" > /dev/null 2>&1 || true
sleep 1
pkill -f "[a]rtisan schedule:work" > /dev/null 2>&1 || true
# Tugas otomatis (Alpa harian, pengingat lupa absen pulang) berjalan selama Codespace menyala.
setsid nohup php artisan schedule:work > storage/logs/schedule.log 2>&1 < /dev/null &
# setsid: server dipisah dari proses pemanggil, supaya tidak ikut mati saat perintah start Codespaces selesai.
setsid nohup php artisan serve --host=0.0.0.0 --port=8000 > storage/logs/serve.log 2>&1 < /dev/null &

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
