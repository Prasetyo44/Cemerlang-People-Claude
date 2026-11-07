# Server uji coba Cemerlang People (GitHub Codespaces)

Server ini hanya untuk mencoba. Isinya data contoh, bukan data karyawan asli. Jangan memasukkan data asli ke sini.

## Membuka web

1. Tunggu sampai terminal di bawah selesai (sekitar 5 menit untuk pertama kali).
2. Buka tab **PORTS** di bagian bawah, cari port **8000 (Cemerlang People)**, lalu klik ikon bola dunia untuk membuka web.
3. Login memakai salah satu akun di bawah. Kata sandi semua akun: `password`.

| Peran | Email | NIK (untuk aplikasi HP) |
|---|---|---|
| Tim IT (semua menu) | it@demo.cemerlang.test | - |
| President Director | budi@demo.cemerlang.test | DEMO001 |
| General Manager (Direksi) | sri@demo.cemerlang.test | DEMO002 |
| Manager Tinta | andi@demo.cemerlang.test | DEMO003 |
| Kepala QC Tinta | rina@demo.cemerlang.test | DEMO004 |
| Staff QC | joko@demo.cemerlang.test | DEMO005 |
| Kepala HRD | dewi@demo.cemerlang.test | DEMO006 |
| Staff HRD | fajar@demo.cemerlang.test | DEMO007 |
| Sales Retail (absen GPS, kunjungan) | agus@demo.cemerlang.test | DEMO008 |
| Finance | maya@demo.cemerlang.test | DEMO009 |
| Teknisi Maintenance (e-Tiket perbaikan) | hendra@demo.cemerlang.test | DEMO010 |
| Security pihak ketiga, Danru pos (absen jaga, serah terima, atur jadwal) | slamet@demo.cemerlang.test | GAS-0112 |
| Security pihak ketiga, jaga malam | bambang@demo.cemerlang.test | GAS-0145 |

## Mencoba daftar akun sendiri

Karyawan **DEMO013** (Rizky Ramadhan) dan **DEMO014** (Putri Ayu) belum punya akun.

1. Di halaman login web klik **Daftar**, atau di aplikasi HP ketuk **Belum punya akun? Daftar dengan NIK**.
2. Isi NIK (misalnya `DEMO013`), no. HP, dan kata sandi baru.
3. Setelah daftar, hanya halaman **Biodata Saya** yang terbuka. Isi biodata dan foto KTP, lalu kirim.
4. Login sebagai HRD (`dewi@demo.cemerlang.test`), buka **Karyawan > Biodata & Pendaftaran**, lalu klik **Verifikasi**. Setelah itu semua menu karyawan terbuka.

## Mencoba serah terima jaga security

1. Login sebagai Slamet (`GAS-0112`). Buka **Serah Terima Jaga**: buku jaga Security Pagi hari ini sudah terbuka.
2. Klik **Tambah kegiatan** untuk mencatat jam dan uraian, **Periksa barang** untuk kondisi HT, senter, dan lainnya.
3. Klik **Serahkan tugas** di akhir shift.
4. Login sebagai Bambang (`GAS-0145`), buka buku jaga yang diserahkan, lalu **Terima tugas**. Buku jaga malam Bambang langsung terbuka.
5. Slamet (Danru) atau HRD menekan **Mengetahui** pada serah terima yang sudah diterima.
6. Kendaraan supplier yang datang dicatat di **Kendaraan Supplier** (tombol **Catat kedatangan**, lalu **Catat keluar**).
7. Jadwal siapa jaga shift apa ada di **Jadwal Jaga Security**. Jam kerja shift diatur HRD di **Shift & Jam Kerja** (centang "Shift security").

## Mencoba form kunjungan customer

1. Buka `/form/kunjungan-customer` (tanpa login). Isi data lalu **Kirim data kunjungan**.
2. Login sebagai HRD (`dewi@demo.cemerlang.test`) atau Tim IT, buka **Aset & Umum > Customer Visit**. Kunjungan baru langsung muncul dan ada notifikasi.
3. Tombol **Tautan form** untuk menyalin tautan yang dikirim ke customer, **Atur form** untuk mengubah judul, keterangan, atau menutup form.

## Mencoba aplikasi Android

1. Di tab **PORTS**, klik kanan port 8000, pilih **Port Visibility**, lalu **Public**.
2. Salin alamat port 8000, misalnya `https://nama-codespace-8000.app.github.dev`.
3. Pasang APK uji coba di HP, ketuk **Server: ...** di bawah tombol Masuk, tempel alamat tadi, lalu **Simpan**.
4. Login dengan NIK, misalnya `DEMO008` untuk mencoba absen GPS dan kunjungan.

## Memperbarui ke versi terbaru

Di terminal, jalankan satu perintah ini (ganti `nama-branch` bila diminta pindah branch, atau hapus untuk branch yang sedang dipakai):

```
bash .devcontainer/perbarui.sh nama-branch
```

Perintah ini mengambil kode terbaru, mengisi ulang data contoh, lalu menyalakan web lagi dalam mode cepat.

Bila web masih terasa lambat, pilih wilayah Codespace terdekat: github.com → Settings → Codespaces → **Region** → *Southeast Asia*, lalu buat Codespace baru.

## Mengulang dari awal

Jalankan di terminal: `php artisan migrate:fresh --seed`

Codespace berhenti sendiri bila tidak dipakai 30 menit. Buka lagi dari github.com/codespaces; data tetap tersimpan.

## Bila web tidak terbuka (error 502)

Artinya server web belum menyala. Jalankan di terminal: `bash .devcontainer/jalankan.sh`, tunggu sampai muncul "Cemerlang People sudah berjalan di port 8000", lalu muat ulang halaman web.
