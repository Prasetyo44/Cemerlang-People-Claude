# Panduan Perawatan Ichiban HRIS

Panduan ini untuk tim IT atau HRD yang merawat aplikasi, **bukan untuk programmer**. Bacalah dari atas sekali, lalu pakai bagian "Mau mengubah apa?" sebagai daftar cepat.

## 1. Prinsip: tiga lapis perawatan

| Lapis | Contoh | Siapa yang mengerjakan | Perlu programmer? |
|---|---|---|---|
| **1. Lewat panel web** | Karyawan baru, shift, hari libur, alur approval, uang makan lembur, persen BPJS, menu per peran | HRD / Tim IT / Direksi | Tidak |
| **2. Server berjalan otomatis** | Memasang versi baru ke server, memperbarui sertifikat HTTPS | GitHub Actions (otomatis) | Tidak |
| **3. Mengubah kode** | Menambah menu baru, mengubah rumus, memperbaiki error | Claude Code atau freelancer, **selalu lewat Pull Request + tes otomatis** | Ya, tapi bisa dibantu Claude |

Sebagian besar kebutuhan sehari-hari cukup di **lapis 1**. Coba cari dulu di panel sebelum meminta perubahan kode.

## 2. Mau mengubah apa? Buka menu apa?

Semua menu di bawah ada di panel web (sidebar kiri). Kolom "Siapa" adalah peran yang bisa mengubahnya. Kendali penuh (pengaturan, alur approval, cara hitung lembur, akun & peran) ada di **Tim IT / super admin**; HRD menjalankan pekerjaan harian.

| Mau mengubah | Menu | Siapa |
|---|---|---|
| Data karyawan, karyawan baru/keluar | Karyawan → **Data Karyawan** | HRD |
| Buat akun login karyawan | Data Karyawan → buka karyawan → **Buat akun login** | HRD |
| Karyawan ganti HP / HP hilang | Data Karyawan → buka karyawan → **Reset HP terdaftar** | HRD |
| Foto profil karyawan (karyawan juga bisa memasang sendiri lewat **Profil** di web atau menu **Akun** di HP) | Data Karyawan → buka karyawan → **Foto profil** | HRD |
| Ukuran foto profil paling besar (bawaan 5 MB) | Pengaturan → **Pengaturan Umum** → Foto profil | Tim IT |
| Lupa kata sandi, ubah peran (HRD, Direksi, Finance, dll.) | Sistem → **Akun Pengguna** | Tim IT |
| Mewajibkan verifikasi 2 langkah (kode dari Google/Microsoft Authenticator) untuk peran tertentu | Pengaturan → **Pengaturan Umum** → Keamanan login (bawaan: tidak diwajibkan) | Tim IT |
| Batas login HP gagal dari satu jaringan (bawaan 30 kali per 15 menit) dan lama login di HP berlaku (bawaan 180 hari) | Pengaturan → **Pengaturan Umum** → Keamanan login | Tim IT |
| API Key Google Maps untuk peta Pantauan Sales (kosong = OpenStreetMap) | Pengaturan → **Pengaturan Umum** → Peta Google Maps | Tim IT |
| HP pemilik akun hilang/ganti HP sehingga kode 2 langkah tidak bisa dipakai | Sistem → **Akun Pengguna** → tombol **Reset verifikasi 2 langkah** | Tim IT |
| Membuka/menutup lowongan kerja yang tampil di halaman karir (`/karir`) | Karyawan → **Lowongan Kerja** | HRD |
| Judul, kalimat pembuka, dan pesan setelah melamar di halaman karir; menutup semua lamaran sementara | Karyawan → **Lowongan Kerja** → tombol **Atur halaman karir** | HRD |
| Nilai lulus tes rekrutmen (bawaan 70 dari 100) | Pengaturan → **Pengaturan Umum** → Rekrutmen | Tim IT |
| Menjadwalkan tes/wawancara, mengisi nilai, mengirim WhatsApp ke pelamar, membuat data karyawan dari pelamar yang diterima | Karyawan → **Rekrutmen** → buka kandidat | HRD |
| Membuat kontrak kerja digital (PKWT/PKWTT) dan mengirimnya ke Direksi | Karyawan → **Kontrak Kerja** → **Buat kontrak** | HRD |
| Mengisi upah dan menandatangani kontrak atas nama perusahaan | Karyawan → **Kontrak Kerja** → buka kontrak → **Tanda tangani sebagai Direksi** | Direksi |
| Isi/pasal template kontrak PKWT dan PKWTT | Karyawan → **Kontrak Kerja** → **Isi template kontrak** | Tim IT (HRD hanya melihat) |
| Lama maksimal satu kontrak PKWT (bawaan 60 bulan) | Pengaturan → **Pengaturan Umum** → Rekrutmen dan kontrak kerja | Tim IT |
| Menjalankan penilaian 360 (karyawan dinilai atasan, rekan satu tim, bawahan, dan departemen terkait): buat putaran, tambah karyawan, cek/ubah penilai yang diusulkan, mulai, tutup, terbitkan hasil | Karyawan → **Penilaian 360** | HRD |
| Bobot tiap kelompok penilai (bawaan atasan 40%, rekan 30%, bawahan 20%, departemen terkait 10%), minimal penilai agar hasil kelompok tampil (bawaan 3), dan daftar pertanyaan | Pengaturan → **Aturan Penilaian 360** | Tim IT (HRD hanya melihat) |
| Mengisi penilaian 360 untuk rekan kerja dan melihat hasil sendiri | Karyawan → **Penilaian 360 Saya** (web) atau menu **Penilaian 360** di HP | Semua karyawan |
| Memproses pengajuan resign, mencatat kontrak habis/PHK/pensiun, mencentang pengembalian barang, membuat paklaring | Karyawan → **Karyawan Keluar** | HRD |
| Batas hari pengajuan resign (bawaan 30 hari) dan daftar barang/serah terima yang dicek saat karyawan keluar | Pengaturan → **Pengaturan Umum** → Karyawan keluar | Tim IT |
| Menghidupkan atau mematikan satu fitur untuk seluruh perusahaan (misalnya Purchase, Kasbon, Rekrutmen, Security), di website dan HP sekaligus | Sistem → **Fitur Aktif** | Tim IT saja |
| Menu apa saja yang tampil untuk tiap peran dan tiap jabatan (daftar jabatan otomatis ikut menu Jabatan) | Sistem → **Menu per Peran** | Tim IT |
| Cabang, titik GPS dan radius kantor | Pengaturan → **Cabang & Lokasi** | HRD |
| Departemen, jabatan | Pengaturan → **Departemen & Bagian** / **Jabatan** | HRD |
| Jam kerja, jam istirahat, toleransi telat | Absensi → **Shift & Jam Kerja** | HRD |
| Jadwal shift bergilir per orang per hari (pagi/siang/malam/libur), buat rotasi beberapa minggu sekaligus, salin minggu lalu. Kotak kosong = ikut shift tetap di Data Karyawan | Absensi → **Jadwal Shift** | HRD, Kepala ke atas (bawahannya), admin yang boleh mengisi SPL (departemennya). Matikan lewat Sistem → **Fitur Aktif** |
| Pelatihan karyawan: rencana, peserta (per orang atau satu departemen), kehadiran, nilai, unggah sertifikat (otomatis masuk Dokumen karyawan + pengingat habis berlaku) | Karyawan → **Pelatihan** | HRD (Direksi & Kepala ke atas hanya melihat). Pengingat peserta: Pengaturan Umum → **Pelatihan** (Tim IT) |
| Mutasi, promosi, demosi, rotasi (jabatan/departemen/cabang/atasan) dengan SK bernomor; data karyawan berubah otomatis pada tanggal berlaku. Gaji tetap diubah Direksi di Data Gaji | Karyawan → **Mutasi & Promosi** | HRD mengusulkan, Direksi menyetujui |
| Evaluasi akhir masa percobaan / akhir kontrak: dibuat otomatis untuk atasan langsung, atasan menilai (web atau HP menu Evaluasi Bawahan), Direksi memutuskan. Perpanjangan masa percobaan langsung mengubah tanggalnya | Karyawan → **Evaluasi Percobaan & Kontrak** | Atasan mengisi, Direksi memutuskan, HRD menindaklanjuti |
| Berapa hari sebelumnya evaluasi dibuat, dan kriteria penilaiannya | Pengaturan Umum → **Evaluasi masa percobaan & akhir kontrak** | Tim IT |
| Melihat bagan struktur organisasi (per orang atau per departemen). Bagan dibuat otomatis; untuk mengubahnya, ubah kolom **Atasan langsung** / **Departemen** di Data Karyawan, atau **Induk departemen** di menu Departemen | Karyawan → **Struktur Organisasi** (HP: Struktur Organisasi) | Semua karyawan melihat; HRD mengubah datanya |
| Kotak saran: karyawan mengirim saran/ide/keluhan (boleh tanpa nama, dapat kode lacak); HRD/Direksi menanggapi | Karyawan → **Kotak Saran** (HP: Saran & Survei) | Semua karyawan mengirim; HRD/Direksi menanggapi |
| Survei anonim: susun pertanyaan (nilai 1-5, pilihan, isian), pilih departemen, buka/tutup, lihat rekap | Karyawan → **Survei Anonim** | HRD menyusun; HRD & Direksi melihat rekap |
| Batas saran per hari dan jumlah pengisi minimal agar rekap survei tampil | Pengaturan Umum → **Kotak saran & survei anonim** | Tim IT |
| Laporan K3 (kecelakaan kerja / hampir celaka): semua karyawan bisa melapor dari web atau HP; petugas mengisi penyebab & perbaikan lalu menutup | K3 → **Laporan K3** | Lapor: semua karyawan. Tindak lanjut: HRD + departemen petugas K3 |
| APD yang diberikan ke karyawan (helm, sepatu, sarung tangan, dll.) dan jadwal gantinya | K3 → **APD Karyawan** → **Berikan APD** | HRD + departemen petugas K3 |
| Departemen petugas K3, daftar APD & masa gantinya, pengingat APD | Pengaturan → **Pengaturan Umum** → bagian K3 | Tim IT |
| Hari libur nasional (isi tiap awal tahun) | Absensi → **Hari Libur** | HRD |
| Cuti bersama | Absensi → **Cuti Bersama** | HRD |
| Jenis cuti dan jatah per tahun | Pengaturan → **Jenis Cuti & Izin**, Karyawan → **Saldo Cuti** | HRD |
| Siapa yang menyetujui cuti/lembur/reimburse | Pengaturan → **Alur Approval** | Tim IT (HRD hanya melihat) |
| Uang makan lembur, pengali Sabtu/Minggu/libur, hari yang selalu dihitung lembur (bawaan Sabtu & Minggu) | Pengaturan → **Aturan Lembur** | Tim IT (HRD hanya melihat) |
| Jenis lembur baru (biasa, cuci jerigen, spray, ...) dan cara hitungnya: per jam, tarif tetap, per orang, atau borongan | Pengaturan → **Jenis Lembur** | Tim IT |
| Tarif dan keterangan jenis lembur yang sudah ada | Pengaturan → **Jenis Lembur** → Ubah | HRD / Tim IT |
| Akurasi GPS absen, umur foto kunjungan, scan ganda security, hari layanan ATK | Pengaturan → **Pengaturan Umum** | Tim IT (HRD hanya melihat) |
| Upah Harian Lepas (bawaan Rp150.000/hari), hari lapor ke Finance (Kamis), hari transfer (Sabtu), sakit ber-SKD dibayar | Pengaturan → **Pengaturan Umum** | Tim IT (HRD hanya melihat) |
| Cuti/izin Harian Lepas (duka, menikah) dibayar atau tidak, lapor upah HL ke Finance | Payroll → **Rekap Harian Lepas** | HRD |
| Kode Dok. ISO, Revisi, Tgl. Terbit form; awalan nomor pengajuan (CT, IZ, SPL, dll.) | Pengaturan → **Penomoran Dokumen** | Tim IT (HRD hanya melihat) |
| Kode Dok. form Laporan Kunjungan Teknisi (cat & tinta) | Lapangan → **Laporan Kunjungan Teknisi** → tombol **Kepala formulir** | HRD |
| Cadangan (backup) database harian, unduh cadangan | Sistem → **Cadangan Data** | Tim IT |
| Melihat siapa mengubah data apa dan kapan (nilai lama → baru), misalnya data karyawan, saldo cuti, pengaturan, akun | Sistem → **Riwayat Perubahan** (hanya dibaca; nominal gaji hanya terlihat oleh Direksi) | Tim IT, Direksi |
| Memasukkan banyak data sekaligus dari Excel (data karyawan, saldo cuti; data gaji & rekening khusus Direksi). Unduh file contoh dulu, isi, unggah, periksa, lalu simpan | Sistem → **Impor dari Excel** | Tim IT (gaji: Direksi) |
| Mencetak SPL, Surat Ijin/Cuti, Reimbursement (dengan kotak Kode Dok.) | Buka pengajuannya → tombol **Cetak** | Pemohon, atasan, HRD |
| Batas (plafon) reimbursement per tahun untuk tiap jenjang jabatan (0 = tanpa batas) | Pengaturan Umum → **Plafon reimbursement per tahun** | Tim IT |
| Persen BPJS, batas upah BPJS (Jaminan Pensiun berubah tiap tahun) | Payroll → **Aturan BPJS & BCA** | Direksi |
| Rekening, Corporate ID, Transfer Type KlikBCA | Payroll → **Aturan BPJS & BCA** | Direksi |
| Aturan THR (tunjangan tetap ikut dihitung, masa kerja minimal, batas hari bayar sebelum hari raya) | Payroll → **Aturan BPJS & BCA** → bagian THR keagamaan | Direksi |
| Laporan iuran BPJS bulanan (Kesehatan & Ketenagakerjaan) untuk dicocokkan dengan EDABU dan SIPP | Payroll → **Penggajian** → buka periode bulanan → tombol **Laporan BPJS** (nomor kartu BPJS diambil dari Biodata Karyawan) | Direksi, Finance |
| Membayar THR bersama gaji | Payroll → **Penggajian** → buka periode → tombol **Tambah THR** | Direksi |
| Menambah/mengurangi THR tiap karyawan, pengali (misal 1,5 bulan untuk semua), atau kembali ke hitungan sistem | Payroll → **THR** | Direksi |
| Melihat ringkasan perusahaan sebulan (jumlah karyawan, kehadiran & keterlambatan per departemen, biaya gaji, lembur, BPJS, kontrak yang akan habis, rekrutmen, karyawan keluar) | **Dasbor Direksi** (menu paling atas) → pilih bulan | Direksi (hanya lihat) |
| Menambah/mengubah KPI tiap departemen (nama, satuan, arah, bobot, angka otomatis dari absensi/lembur/kunjungan), atau memasang contoh KPI | Pengaturan → **KPI Departemen** → tombol **Pasang contoh KPI** / **Tambah KPI** | Direksi, Tim IT |
| Mengisi target bulanan tiap KPI departemen (bisa salin dari bulan lalu) | **Laporan Departemen** → pilih departemen dan bulan → kolom Target → Simpan | Direksi, Tim IT |
| Mengisi realisasi dan catatan KPI departemen | **Laporan Departemen** → departemennya sendiri → kolom Realisasi → Simpan | Kepala/Manager departemen itu |
| Batas warna kuning laporan departemen (bawaan 80%) | Pengaturan → **Pengaturan Umum** → Laporan departemen | Tim IT |
| Membuat semua departemen sesuai struktur organisasi (SO-TGR Rev 04) beserta contoh KPI-nya di server baru | Jalankan sekali: `php artisan db:seed --class=OrganizationStructureSeeder --force` (aman diulang) | Tim IT |
| Gaji pokok, tunjangan, rekening karyawan | Payroll → **Data Gaji** | Direksi |
| Mengunci absensi bulan lalu agar tidak berubah | Absensi → **Tutup Periode** | HRD |
| Mesin absensi kantor (Magic Fiface) | Sistem → **Mesin Absensi** | Tim IT |
| Pengumuman untuk karyawan | **Pengumuman** | HRD |

Setiap perubahan di panel langsung berlaku, tidak perlu restart server. Sebelum mengubah angka penting (BPJS, lembur, rekening), catat dulu nilai lamanya supaya mudah dikembalikan.

## 3. Pekerjaan rutin

**Setiap awal tahun**
- Isi hari libur nasional dan cuti bersama tahun baru.
- Periksa jatah cuti tahunan di Saldo Cuti.
- Perbarui **batas upah Jaminan Pensiun** di Aturan BPJS & BCA (BPJS mengumumkannya tiap tahun).
- Bila form ISO direvisi, perbarui Revisi dan Tgl. Terbit di **Penomoran Dokumen**.
- Minta akuntan memeriksa tabel tarif PPh 21 (TER). Tabel ini masih di kode; bila pemerintah mengubahnya, minta Claude/freelancer memperbarui (lihat bagian 5).

**Setiap bulan**
- Setelah gaji dibayar, kunci periode di Tutup Periode.

**Bila karyawan keluar**
- Nonaktifkan karyawan (jangan dihapus, supaya riwayat absen dan gaji tetap ada).
- Nonaktifkan akunnya di Sistem → Akun Pengguna.

## 4. Bila ada masalah

| Masalah | Coba ini dulu |
|---|---|
| Karyawan tidak bisa login di HP baru | Reset HP terdaftar (lihat tabel di atas), lalu karyawan login lagi. |
| "Sinyal GPS belum akurat" terus muncul | Minta karyawan ke tempat terbuka. Bila di lokasi tertentu memang sulit, longgarkan di **Pengaturan Umum**. |
| Absen mesin kantor tidak masuk | Pastikan komputer penghubung mesin (folder `machine-bridge`, baca `PANDUAN.txt`) menyala dan terhubung internet. Cek status mesin di Sistem → Mesin Absensi. |
| Karyawan tidak melihat menu tertentu | Cek dulu Sistem → Fitur Aktif (apakah fiturnya dimatikan), lalu Sistem → Menu per Peran, lalu peran akunnya di Sistem → Akun Pengguna. |
| Approval tidak sampai ke atasan | Cek Pengaturan → Alur Approval, dan pastikan atasan karyawan sudah diisi di Data Karyawan. |
| Web menampilkan error / halaman putih | Catat jam kejadian dan langkahnya, ambil screenshot, lalu laporkan (lihat bagian 5). Jangan mengubah database langsung. |

## 5. Mengubah aplikasi dengan Claude Code (aman)

Untuk perubahan yang tidak ada di panel, minta bantuan **Claude Code** (claude.ai/code) yang terhubung ke repository GitHub ini.

**Cara meminta perubahan**
1. Tulis permintaan dalam bahasa sehari-hari, misalnya: *"Tambahkan kolom nomor BPJS di data karyawan dan tampilkan di slip gaji."*
2. Claude akan membuat **cabang (branch)** baru dan **Pull Request (PR)**. Kode di server asli belum berubah pada tahap ini.
3. Tunggu tanda centang **hijau** di PR. Itu artinya semua tes otomatis (lebih dari 160 tes) lulus.
4. Coba perubahannya di **Codespaces** (lihat `.devcontainer/README.md`) sebelum disetujui.
5. Bila sudah sesuai, klik **Merge** di PR. Server akan diperbarui otomatis.

**Aturan penting**
- **Jangan merge PR yang tandanya merah (gagal).** Minta Claude memperbaikinya dulu.
- Satu PR untuk satu perubahan. Lebih mudah dicek dan mudah dibatalkan.
- Minta Claude selalu menambah tes untuk perubahan yang dibuat.
- Bila ada yang salah setelah merge, minta Claude: *"Batalkan (revert) PR nomor X."* GitHub juga punya tombol **Revert** di halaman PR.
- Jangan memberikan kata sandi server, rekening, atau data karyawan asli ke chat mana pun.

## 6. Memperbarui server

Server diperbarui **otomatis** setiap ada PR yang di-merge ke cabang `main`:
1. GitHub menjalankan semua tes dulu.
2. Bila tes lulus, versi baru dipasang ke server. Bila tes gagal, server **tidak** disentuh.
3. Server menyimpan 3 versi terakhir di `/var/www/cemerlang/releases`, dan data (database, file unggahan, `.env`) tetap aman di `/var/www/cemerlang/shared`.

Lihat hasilnya di tab **Actions** di GitHub. Alur "Server uji coba" yang berwarna hijau artinya berhasil.

## 7. Yang JANGAN disentuh

- **Jangan** menjalankan `php artisan migrate:fresh` atau opsi **"Hapus semua data"** di server yang berisi data asli. Perintah ini menghapus seluruh database.
- **Jangan** mengubah atau membagikan file `.env` dan `APP_KEY`. Bila `APP_KEY` berubah, semua orang harus login ulang dan data terenkripsi tidak bisa dibuka.
- **Jangan** mengedit database langsung (misalnya lewat phpMyAdmin). Ubah lewat panel supaya tercatat dan aturannya dicek.
- **Jangan** mengedit file di folder `database/migrations` yang sudah lama. Perubahan struktur database harus lewat file migrasi baru (Claude akan membuatnya).
- **Jangan** menghapus GitHub Secrets (`VPS_HOST`, `VPS_ROOT_PASSWORD`, `VPS_SSH_KEY`, dll.) kecuali sedang menggantinya.
- **Jangan** menghapus karyawan yang sudah punya absensi atau gaji; nonaktifkan saja.

## 8. Istilah singkat

| Istilah | Artinya |
|---|---|
| Repository (repo) | Tempat penyimpanan seluruh kode aplikasi di GitHub. |
| Branch (cabang) | Salinan kode untuk mengerjakan satu perubahan tanpa mengganggu versi utama. |
| Pull Request (PR) | Usulan perubahan yang bisa dicek dulu sebelum digabung ke `main`. |
| Merge | Menyetujui dan menggabungkan PR ke `main`. |
| Tes otomatis | Program yang mengecek fitur-fitur utama masih benar setiap ada perubahan. |
| Codespaces | Server uji coba sementara di GitHub, berisi data contoh. |
| Migrasi | File yang mengubah struktur database (menambah tabel/kolom). |
