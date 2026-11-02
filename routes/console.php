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
