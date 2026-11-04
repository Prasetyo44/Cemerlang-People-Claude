# Aplikasi Android Cemerlang People

Aplikasi karyawan (Flutter) yang terhubung ke API HRIS (`/api/v1`). Fitur:

- Login dengan NIK/email. Satu akun terikat ke satu HP; reset perangkat dilakukan HRD/IT di panel.
- Absen masuk/pulang dengan GPS (khusus karyawan lapangan), menolak fake GPS dan sinyal lemah. Ada juga riwayat absensi per bulan.
- Cuti / izin / sakit (foto SKD) / dinas luar, koreksi absensi, dan pembatalan pengajuan.
- Persetujuan untuk atasan, HRD, dan Direksi: setujui atau tolak dengan catatan.
- Lembur (SPL): Kepala ke atas bisa mengajukan SPL dan mengisi hasil lembur.
- Reimbursement dengan beberapa nota dan foto nota.
- Kunjungan customer / dinas luar: foto kamera di lokasi, GPS, kegiatan Sales Retail, hasil, dan tindak lanjut.
- Slip gaji yang sudah dikonfirmasi Direksi.
- Tiket perbaikan (sejak 1.3.0): Kepala melapor kerusakan dengan foto; teknisi Maintenance menentukan penanganan dan PIC, mencatat pengerjaan + foto, dan melaporkan hasil; pemohon menerima atau mengembalikan hasilnya.
- Pos Security (sejak 1.4.0): petugas security login dengan kode petugas (misalnya GAS-0112), mencatat orang/kendaraan keluar (dinas luar, izin keluar, pengiriman barang) dengan foto dalam kendaraan dan surat jalan, melihat izin yang disetujui hari ini, dan mencatat saat kembali.

## Mendapatkan APK tanpa memasang apa pun

1. Buka tab **Actions** di GitHub, pilih **Aplikasi Android**, lalu klik **Run workflow**.
2. Setelah selesai (sekitar 10 menit), buka hasil run itu dan unduh artifact **cemerlang-people-apk**.
3. Kirim file `app-release.apk` ke HP karyawan dan pasang.

Alamat server diambil dari *Settings → Secrets and variables → Actions → Variables* dengan nama `API_BASE_URL`, misalnya `https://api.ichiban.id`.

## Kunci rilis (wajib sebelum dibagikan ke karyawan)

APK harus selalu ditandatangani dengan kunci yang sama. Tanpa itu, HP karyawan menolak pembaruan. Kunci **tidak boleh** masuk repo.

1. Buat kunci sekali saja, di komputer IT:
   `keytool -genkey -v -keystore cemerlang-people.jks -keyalg RSA -keysize 2048 -validity 10000 -alias cemerlang`
2. Simpan file `.jks` dan kata sandinya di tempat aman, misalnya brankas IT, dengan salinan cadangan.
3. Isi *Settings → Secrets and variables → Actions → Secrets*:
   - `ANDROID_KEYSTORE_BASE64`: hasil `base64 -w0 cemerlang-people.jks`
   - `ANDROID_KEYSTORE_PASSWORD`
   - `ANDROID_KEY_ALIAS`: misalnya `cemerlang`
   - `ANDROID_KEY_PASSWORD`

Selama secrets belum diisi, APK memakai kunci debug. APK itu hanya untuk uji coba.

## Build di komputer sendiri (opsional)

Perlu Flutter 3.47 dan Android Studio.

```
cd mobile-app
flutter pub get
flutter test
flutter build apk --release --dart-define=API_BASE_URL=https://api.ichiban.id
```

Untuk kunci rilis lokal, buat `android/key.properties` (sudah di-*ignore* git):

```
storeFile=/path/ke/cemerlang-people.jks
storePassword=...
keyAlias=cemerlang
keyPassword=...
```

## Menaikkan versi

Ubah `version: 1.0.0+1` di `pubspec.yaml`. Angka setelah `+` harus selalu naik untuk setiap APK baru.
