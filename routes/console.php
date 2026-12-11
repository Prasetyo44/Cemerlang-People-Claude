<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tugas otomatis harian. Server menjalankannya lewat cron "php artisan schedule:run" tiap menit
 * (sudah dipasang oleh skrip server dan Codespaces).
 */

// Pagi hari: karyawan yang kemarin tidak absen sama sekali di hari kerja tercatat Alpa.
Schedule::command('absensi:tutup-hari')->dailyAt('07:00')->withoutOverlapping();

// Tiap 15 menit: ingatkan yang sudah lewat 1 jam dari jam pulang shift tapi belum absen pulang.
Schedule::command('absensi:ingatkan-pulang')->everyFifteenMinutes()->withoutOverlapping();

// Tiap malam: cadangan database + file unggahan, disimpan 14 hari (menu Sistem > Cadangan Data).
Schedule::command('cadangan:buat')->dailyAt('01:30')->withoutOverlapping();

// Tiap pagi: ingatkan HRD/atasan tentang kontrak, masa percobaan, dan dokumen yang akan habis.
Schedule::command('kontrak:ingatkan')->dailyAt('08:00')->withoutOverlapping();

// Pagi hari lapor (bawaan Kamis, menu Pengaturan Umum): ingatkan HRD melaporkan upah Harian Lepas minggu lalu ke Finance.
Schedule::command('harian-lepas:ingatkan')->dailyAt('07:30')->withoutOverlapping();

// Tiap malam: nonaktifkan karyawan yang hari kerja terakhirnya sudah lewat (menu Karyawan Keluar).
Schedule::command('karyawan:nonaktifkan-keluar')->dailyAt('00:30')->withoutOverlapping();

// Tiap malam: hapus token login HP yang sudah kedaluwarsa (lama berlaku di Pengaturan Umum).
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:30')->withoutOverlapping();

// Tiap pagi: ingatkan peserta pelatihan yang akan mulai (berapa hari sebelumnya diatur di Pengaturan Umum).
Schedule::command('pelatihan:ingatkan')->dailyAt('07:15')->withoutOverlapping();

// Tiap pagi: ingatkan petugas K3 tentang APD karyawan yang perlu diganti (berapa hari sebelumnya diatur di Pengaturan Umum).
Schedule::command('k3:ingatkan')->dailyAt('07:20')->withoutOverlapping();

// Tiap malam: berlakukan mutasi/promosi yang sudah disetujui Direksi dan tanggal berlakunya sudah tiba.
Schedule::command('mutasi:berlakukan')->dailyAt('00:40')->withoutOverlapping();
Schedule::command('evaluasi:buat')->dailyAt('07:25')->withoutOverlapping();
Schedule::command('survei:tutup')->dailyAt('00:45')->withoutOverlapping();
