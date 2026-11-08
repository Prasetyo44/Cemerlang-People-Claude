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
            activity(self::LOG_NAME)
                ->event('updated')
                ->withProperties(['attributes' => ['value' => $value], 'old' => ['value' => $old]])
                ->log($key);
        }
    }
}
