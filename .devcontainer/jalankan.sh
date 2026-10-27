#!/usr/bin/env bash
# Menjalankan web Cemerlang People di port 8000 setiap Codespace dinyalakan.
set -uo pipefail
cd "$(dirname "$0")/.."

pkill -f "artisan serve" > /dev/null 2>&1 || true
nohup php artisan serve --host=0.0.0.0 --port=8000 > storage/logs/serve.log 2>&1 &

# Supaya aplikasi Android bisa terhubung, alamat port harus "Public". Bila gagal, ubah manual di tab PORTS.
if [ -n "${CODESPACE_NAME:-}" ] && command -v gh > /dev/null; then
    sleep 3
    gh codespace ports visibility 8000:public -c "$CODESPACE_NAME" > /dev/null 2>&1 || true
fi
