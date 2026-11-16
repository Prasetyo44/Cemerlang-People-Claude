#!/usr/bin/env bash
# Memperbarui Codespace ke versi terbaru dari GitHub, mengisi ulang data contoh, lalu menyalakan web lagi.
# Pakai: bash .devcontainer/perbarui.sh            (branch yang sedang dipakai)
#        bash .devcontainer/perbarui.sh nama-branch (pindah ke branch lain)
set -euo pipefail
cd "$(dirname "$0")/.."

branch="${1:-$(git rev-parse --abbrev-ref HEAD)}"
echo "-- Mengambil versi terbaru branch $branch..."
# Hook git-lfs bawaan Codespace bisa gagal (git-lfs tidak terpasang); repo ini tidak memakai LFS, jadi hook dimatikan.
git -c core.hooksPath=/dev/null fetch origin "$branch"
git -c core.hooksPath=/dev/null checkout -f "$branch"
git -c core.hooksPath=/dev/null reset --hard "origin/$branch"

bash .devcontainer/siapkan.sh
