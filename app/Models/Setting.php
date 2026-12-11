<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan perusahaan yang diubah HRD/IT dari panel tanpa mengubah kode, misalnya uang makan lembur dan persentase BPJS.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /**
     * Nilai bawaan bila belum pernah diubah di panel.
     *
     * @var array<string, mixed>
     */
    public const DEFAULTS = [
        'overtime.meal_allowance' => 15000,
        'overtime.meal_min_minutes' => 180,
        // Kata nama departemen (cara lama). Dipindah ke daftar departemen di bawah saat Aturan Lembur disimpan.
        'overtime.meal_excluded_departments' => ['Delivery'],
        'overtime.meal_excluded_department_ids' => [],
        'overtime.saturday_multiplier' => 1,
        'overtime.sunday_multiplier' => 2,
        'overtime.holiday_multiplier' => 1,
        'payroll.bpjs_health_company_rate' => 4,
        'payroll.bpjs_health_employee_rate' => 1,
        'payroll.bpjs_health_wage_cap' => 12_000_000,
        'payroll.bpjs_jht_company_rate' => 3.7,
        'payroll.bpjs_jht_employee_rate' => 2,
        'payroll.bpjs_jp_company_rate' => 2,
        'payroll.bpjs_jp_employee_rate' => 1,
        'payroll.bpjs_jp_wage_cap' => 10_547_400,
        'payroll.bpjs_jkk_rate' => 0.24,
        'payroll.bpjs_jkm_rate' => 0.3,
        'payroll.bca_corporate_id' => '',
        'payroll.bca_company_code' => '',
        'payroll.bca_debit_account' => '',
        'payroll.bca_transfer_type' => 'BCA',
        'thr.include_fixed_allowance' => true,
        'security.two_factor_roles' => [],
        'features.disabled' => [],
        'auth.max_failed_logins_per_ip' => 30,
        'auth.mobile_token_days' => 180,
        'maps.google_api_key' => '',
        'department_kpi.near_percent' => 80,
        'profile.photo_max_mb' => 5,
        'thr.min_service_months' => 1,
        'thr.resign_grace_days' => 30,
        'thr.days_before_holiday' => 7,
        'daily_worker.default_wage' => 150_000,
        'daily_worker.period_start_weekday' => 4,
        'daily_worker.pay_weekday' => 6,
        'daily_worker.pay_sick_with_letter' => true,
        'stationery.service_weekday' => 3,
        'documents.numbering' => [],
        'attendance.gps_max_accuracy_m' => 100,
        'attendance.overtime_only_weekdays' => [6, 0],
        'visit.max_accuracy_m' => 100,
        'visit.max_photo_age_minutes' => 5,
        'security.max_accuracy_m' => 200,
        'security.duplicate_scan_minutes' => 30,
        'company.name' => 'PT Warnatama Cemerlang',
        'company.address' => '',
        'company.city' => 'Tangerang',
        'technician_report.cat' => ['document_no' => 'FR-CAT-TS-01', 'revision' => '01', 'issued_on' => '02-10-2019'],
        'technician_report.tinta' => ['document_no' => 'FR-INK-TS-03', 'revision' => '02', 'issued_on' => '17-01-2023'],
        'recruitment.pass_score' => 70,
        // Penilaian 360: bobot per kelompok penilai (total 100), minimal penilai agar hasil kelompok tampil, dan pertanyaan skala 1–5.
        'review360.weights' => ['atasan' => 40, 'rekan' => 30, 'bawahan' => 20, 'terkait' => 10],
        'review360.min_raters' => 3,
        'review360.max_suggested_per_group' => 5,
        'review360.questions' => [
            'Kualitas kerja: hasil kerja rapi, teliti, dan sesuai standar',
            'Tanggung jawab: menyelesaikan tugas tepat waktu tanpa perlu diingatkan',
            'Kerja sama: mau membantu dan mudah diajak bekerja sama',
            'Komunikasi: menyampaikan informasi dengan jelas dan sopan',
            'Kejujuran dan disiplin: taat aturan, jam kerja, dan dapat dipercaya',
            'Inisiatif: aktif mencari solusi dan memberi ide perbaikan',
        ],
        'contracts.max_pkwt_months' => 60,
        'offboarding.resign_notice_days' => 30,
        'offboarding.checklist_items' => [
            'Kartu karyawan / ID card dikembalikan',
            'Seragam dan APD dikembalikan',
            'Kunci loker/ruangan dikembalikan',
            'Laptop, HP, dan perangkat kantor dikembalikan',
            'Serah terima pekerjaan ke atasan',
            'Akun email dan sistem lain ditutup (Tim IT)',
        ],
        'contracts.template_pkwt' => 'Pada hari ini, {tanggal_kontrak}, yang bertanda tangan di bawah ini:

1. {penanda_tangan}, {jabatan_penanda_tangan}, bertindak untuk dan atas nama {perusahaan}, beralamat di {alamat_perusahaan}, selanjutnya disebut PIHAK PERTAMA.
2. {nama}, nomor induk karyawan {nik}, lahir {tanggal_lahir}, beralamat di {alamat_karyawan}, selanjutnya disebut PIHAK KEDUA.

Kedua pihak sepakat membuat Perjanjian Kerja Waktu Tertentu (PKWT) dengan ketentuan sebagai berikut.

Pasal 1 - Jabatan dan Tempat Kerja
PIHAK PERTAMA mempekerjakan PIHAK KEDUA sebagai {jabatan} pada bagian {departemen}, dengan tempat kerja di {lokasi}. Bila diperlukan, PIHAK PERTAMA dapat menugaskan PIHAK KEDUA ke bagian atau lokasi lain.

Pasal 2 - Jangka Waktu
Perjanjian ini berlaku selama {lama_kontrak}, mulai {mulai} sampai dengan {selesai}. Dalam perjanjian ini tidak ada masa percobaan.

Pasal 3 - Waktu Kerja
Waktu kerja mengikuti jadwal shift yang ditetapkan perusahaan dan Peraturan Perusahaan. Lembur dilakukan berdasarkan Surat Perintah Lembur dan dibayar sesuai ketentuan yang berlaku.

Pasal 4 - Upah
PIHAK KEDUA menerima upah sebesar {upah}, dibayarkan sesuai jadwal penggajian perusahaan, setelah dipotong PPh 21 dan iuran BPJS bagian pekerja sesuai peraturan.

Pasal 5 - Kewajiban PIHAK KEDUA
PIHAK KEDUA wajib mematuhi Peraturan Perusahaan, tata tertib, dan prosedur keselamatan kerja, menjaga rahasia perusahaan, serta mencatat kehadiran melalui sistem absensi perusahaan.

Pasal 6 - Berakhirnya Perjanjian
Perjanjian berakhir pada akhir jangka waktu, atau lebih awal karena pengunduran diri, pelanggaran berat, atau alasan lain yang dibenarkan peraturan perundang-undangan. Saat perjanjian berakhir, PIHAK KEDUA berhak atas uang kompensasi sesuai Peraturan Pemerintah Nomor 35 Tahun 2021. Pihak yang ingin mengakhiri perjanjian lebih awal wajib memberi tahu paling lambat 30 hari sebelumnya.

Pasal 7 - Ketentuan Tambahan
{ketentuan_tambahan}

Pasal 8 - Penutup
Hal yang belum diatur dalam perjanjian ini mengikuti Peraturan Perusahaan dan peraturan perundang-undangan ketenagakerjaan. Perjanjian ini ditandatangani secara elektronik oleh kedua pihak sesuai Undang-Undang Informasi dan Transaksi Elektronik, dan berlaku sama dengan perjanjian yang ditandatangani di atas kertas.',
        'contracts.template_pkwtt' => 'Pada hari ini, {tanggal_kontrak}, yang bertanda tangan di bawah ini:

1. {penanda_tangan}, {jabatan_penanda_tangan}, bertindak untuk dan atas nama {perusahaan}, beralamat di {alamat_perusahaan}, selanjutnya disebut PIHAK PERTAMA.
2. {nama}, nomor induk karyawan {nik}, lahir {tanggal_lahir}, beralamat di {alamat_karyawan}, selanjutnya disebut PIHAK KEDUA.

Kedua pihak sepakat membuat Perjanjian Kerja Waktu Tidak Tertentu (PKWTT) dengan ketentuan sebagai berikut.

Pasal 1 - Jabatan dan Tempat Kerja
PIHAK PERTAMA mengangkat PIHAK KEDUA sebagai karyawan tetap dengan jabatan {jabatan} pada bagian {departemen}, dengan tempat kerja di {lokasi}. Bila diperlukan, PIHAK PERTAMA dapat menugaskan PIHAK KEDUA ke bagian atau lokasi lain.

Pasal 2 - Mulai Bekerja dan Masa Percobaan
PIHAK KEDUA mulai bekerja pada {mulai}. {masa_percobaan}

Pasal 3 - Waktu Kerja
Waktu kerja mengikuti jadwal shift yang ditetapkan perusahaan dan Peraturan Perusahaan. Lembur dilakukan berdasarkan Surat Perintah Lembur dan dibayar sesuai ketentuan yang berlaku.

Pasal 4 - Upah
PIHAK KEDUA menerima upah sebesar {upah}, dibayarkan sesuai jadwal penggajian perusahaan, setelah dipotong PPh 21 dan iuran BPJS bagian pekerja sesuai peraturan.

Pasal 5 - Kewajiban PIHAK KEDUA
PIHAK KEDUA wajib mematuhi Peraturan Perusahaan, tata tertib, dan prosedur keselamatan kerja, menjaga rahasia perusahaan, serta mencatat kehadiran melalui sistem absensi perusahaan.

Pasal 6 - Berakhirnya Hubungan Kerja
Hubungan kerja berakhir karena pengunduran diri, pensiun, meninggal dunia, atau pemutusan hubungan kerja sesuai peraturan perundang-undangan. PIHAK KEDUA yang mengundurkan diri wajib mengajukan permohonan tertulis paling lambat 30 hari sebelumnya.

Pasal 7 - Ketentuan Tambahan
{ketentuan_tambahan}

Pasal 8 - Penutup
Hal yang belum diatur dalam perjanjian ini mengikuti Peraturan Perusahaan dan peraturan perundang-undangan ketenagakerjaan. Perjanjian ini ditandatangani secara elektronik oleh kedua pihak sesuai Undang-Undang Informasi dan Transaksi Elektronik, dan berlaku sama dengan perjanjian yang ditandatangani di atas kertas.',
        'recruitment.career_page' => [
            'is_open' => true,
            'title' => 'Karir',
            'intro' => 'Bergabunglah bersama kami. Pilih lowongan yang sesuai, isi data diri, dan unggah CV Anda. Tim HRD akan menghubungi pelamar yang sesuai lewat WhatsApp atau email.',
            'success_message' => 'Terima kasih, lamaran Anda sudah kami terima. Bila sesuai, tim HRD akan menghubungi Anda lewat WhatsApp atau email untuk tahap berikutnya.',
        ],
        'guest_visit_form' => [
            'is_open' => true,
            'title' => 'Form Kunjungan Customer',
            'intro' => 'Silakan isi data kunjungan Anda. Tim kami akan menyiapkan pertemuan dan menyampaikan ke bagian yang dituju.',
            'success_message' => 'Terima kasih, data kunjungan Anda sudah kami terima. Tunjukkan nomor kunjungan ini kepada security saat tiba.',
            'ask_email' => true,
            'ask_vehicle' => true,
        ],
        // Peserta pelatihan diingatkan sekian hari sebelum mulai (0 = pada hari H pagi).
        'training.reminder_days' => 1,
        // K3: jenis APD => berapa bulan sekali diganti (0 = tidak dijadwalkan). Diubah Tim IT di Pengaturan Umum.
        'safety.ppe_items' => [
            'Helm safety' => 24,
            'Sepatu safety' => 12,
            'Sarung tangan' => 1,
            'Masker' => 1,
            'Kacamata safety' => 12,
            'Earplug / penutup telinga' => 3,
            'Wearpack / seragam kerja' => 12,
            'Rompi' => 24,
        ],
        // Departemen yang ikut menindaklanjuti laporan K3 selain HRD (misalnya HSE).
        'safety.officer_department_ids' => [],
        // Petugas K3 diingatkan APD yang jatuh tempo ganti sekian hari lagi.
        'safety.ppe_reminder_days' => 7,
        // Plafon reimbursement per karyawan per tahun menurut level jabatan (0 = tanpa batas). Kunci = nilai PositionLevel.
        'reimbursement.annual_limits' => [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
        // Kotak saran: paling banyak sekian saran per karyawan per hari (mencegah iseng/spam, termasuk yang anonim).
        'suggestion.daily_limit' => 5,
        // Survei anonim: hasil (dan rincian per departemen) baru tampil bila jumlah pengisi minimal sekian, supaya tidak bisa ditebak.
        'survey.min_responses' => 5,
        // Evaluasi masa percobaan & akhir kontrak dibuat otomatis untuk atasan sekian hari sebelum tanggal berakhir.
        'evaluation.lead_days' => 21,
        // Kriteria penilaian evaluasi (skala 1-5). Diubah Tim IT di Pengaturan Umum; evaluasi yang sudah dibuat tetap memakai kriteria lamanya.
        'evaluation.criteria' => [
            'Kualitas hasil kerja',
            'Produktivitas / kecepatan kerja',
            'Kedisiplinan & kehadiran',
            'Kerja sama tim',
            'Inisiatif & kemauan belajar',
            'Sikap & kepatuhan aturan perusahaan',
        ],
    ];

    private const CACHE_KEY = 'settings.all';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    public const LOG_NAME = 'pengaturan';

    /**
     * Pengaturan rahasia: nilainya tidak ditulis utuh di Riwayat Perubahan.
     *
     * @var list<string>
     */
    public const SECRET_KEYS = ['maps.google_api_key'];

    public static function get(string $key): mixed
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn (): array => self::query()->pluck('value', 'key')->all());

        return array_key_exists($key, $stored) ? $stored[$key] : (self::DEFAULTS[$key] ?? null);
    }

    /**
     * Menyimpan nilai dan mencatatnya di Riwayat Perubahan. Dicatat tanpa "subject" karena kunci pengaturan berupa teks.
     */
    public static function put(string $key, mixed $value): void
    {
        $old = self::get($key);

        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        if ($old != $value) {
            $secret = in_array($key, self::SECRET_KEYS, true);

            activity(self::LOG_NAME)
                ->event('updated')
                ->withProperties([
                    'attributes' => ['value' => $secret ? self::mask($value) : $value],
                    'old' => ['value' => $secret ? self::mask($old) : $old],
                ])
                ->log($key);
        }
    }

    /**
     * API Key Google Maps: yang diisi Tim IT di Pengaturan Umum, atau GOOGLE_MAPS_API_KEY di file .env bila kosong.
     */
    public static function googleMapsKey(): ?string
    {
        $key = trim((string) self::get('maps.google_api_key'));

        if ($key !== '') {
            return $key;
        }

        $fromEnv = trim((string) config('services.google_maps.key'));

        return $fromEnv !== '' ? $fromEnv : null;
    }

    /**
     * Hanya 4 huruf terakhir yang ditampilkan, misalnya "••••3je4".
     */
    private static function mask(mixed $value): string
    {
        $text = (string) $value;

        return $text === '' ? '(kosong)' : '••••'.substr($text, -4);
    }
}
