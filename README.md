# Cemerlang People

Aplikasi HRIS PT Ichiban: absensi (mesin kantor & GPS lapangan), cuti/izin, lembur, reimbursement, kunjungan customer, payroll + file KlikBCA, dan modul pendukung (inventaris, ATK, e-tiket, purchase, kinerja, rekrutmen, security pihak ketiga).

## Mulai dari sini

| Saya ingin... | Baca |
|---|---|
| Merawat aplikasi sehari-hari (tanpa coding) | [PANDUAN-PERAWATAN.md](PANDUAN-PERAWATAN.md) |
| Mencoba aplikasi dengan data contoh | [.devcontainer/README.md](.devcontainer/README.md) |
| Memasang penghubung mesin absensi kantor | [machine-bridge/PANDUAN.txt](machine-bridge/PANDUAN.txt) |
| Melihat daftar perubahan | [CHANGELOG.md](CHANGELOG.md) |

## Isi repository

| Folder | Isi |
|---|---|
| `app/` | Kode web dan API (Laravel + panel Filament). Aturan bisnis ada di `app/Services`. |
| `app/Filament/` | Halaman panel web: menu, formulir, tabel. |
| `database/migrations/` | Struktur database. Jangan ubah file lama; tambah file baru. |
| `tests/` | Tes otomatis. Dijalankan setiap ada Pull Request dan sebelum server diperbarui. |
| `mobile-app/` | Aplikasi Android (Flutter). |
| `machine-bridge/` | Program kecil di komputer kantor yang mengirim data mesin absensi ke server. |
| `.github/` | Alur otomatis: tes, build APK, pasang server. |

## Untuk programmer

```sh
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan test --compact
```

Angka dan aturan bisnis yang mungkin berubah disimpan di tabel `settings` (`App\Models\Setting`) dan diubah dari panel, bukan ditulis langsung di kode.

## Hak cipta

Hak cipta (c) 2026 Prasetyo Utomo. Seluruh hak dilindungi. Kode ini bukan kode terbuka: dilarang menyalin, mengubah, atau menyebarkan tanpa izin tertulis. Lihat [LICENSE](LICENSE).
