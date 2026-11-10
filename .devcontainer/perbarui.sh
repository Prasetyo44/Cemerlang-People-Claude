#!/usr/bin/env bash
# Memperbarui Codespace ke versi terbaru dari GitHub, mengisi ulang data contoh, lalu menyalakan web lagi.
# Pakai: bash .devcontainer/perbarui.sh            (branch yang sedang dipakai)
#        bash .devcontainer/perbarui.sh nama-branch (pindah ke branch lain)
set -euo pipefail
cd "$(dirname "$0")/.."

branch="${1:-$(git rev-parse --abbrev-ref HEAD)}"
echo "-- Mengambil versi terbaru branch $branch..."
git fetch origin "$branch"
git checkout "$branch"
git reset --hard "origin/$branch"

bash .devcontainer/siapkan.sh
