<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Saklar utama fitur yang hanya diubah Tim IT (pemegang sistem) di halaman Fitur Aktif.
 * Fitur yang dimatikan hilang untuk semua orang, termasuk Tim IT, di website maupun aplikasi HP.
 * Fitur inti (login, absensi, data karyawan, biodata, persetujuan, pengaturan, sistem) tidak ada di daftar ini, jadi tidak bisa dimatikan.
 */
class FeatureSwitch
{
    public const SETTING_KEY = 'features.disabled';

    /**
     * Pengelompokan fitur di halaman Fitur Aktif. Setiap kunci adalah kunci di MenuAccess::FEATURES.
     *
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        'Kerja harian' => ['requests', 'shift_schedules', 'overtime', 'visits', 'technician_reports', 'announcements'],
        'Gaji & keuangan' => ['payroll', 'payslips', 'daily_workers', 'reimbursement', 'loans'],
        'Kantor & barang' => ['stationery', 'inventory', 'repairs', 'purchase'],
        'SDM & dokumen' => ['recruitment', 'contracts', 'hr_letters', 'performance', 'review_360', 'training', 'movements', 'evaluations', 'org_chart', 'suggestions', 'surveys', 'department_reports', 'exits', 'reports'],
        'Security & tamu' => ['security', 'guest_visits'],
        'K3' => ['safety'],
    ];

    /**
     * Yang tetap jalan walau semua fitur di atas dimatikan. Ditampilkan sebagai keterangan saja.
     *
     * @var list<string>
     */
    public const CORE = [
        'Login web & aplikasi HP',
        'Absensi (mesin & GPS)',
        'Data karyawan, cabang, departemen, jabatan, shift',
        'Biodata & foto profil',
        'Kotak persetujuan',
        'Pengaturan, Menu per Peran, Fitur Aktif, Riwayat Perubahan, Cadangan Data',
    ];

    public static function isEnabled(string $feature): bool
    {
        return ! in_array($feature, self::disabled(), true);
    }

    /**
     * @return list<string>
     */
    public static function disabled(): array
    {
        return array_values(array_intersect((array) Setting::get(self::SETTING_KEY), array_keys(MenuAccess::FEATURES)));
    }

    /**
     * @return list<string>
     */
    public static function enabled(): array
    {
        return array_values(array_diff(array_keys(MenuAccess::FEATURES), self::disabled()));
    }

    public static function label(string $feature): string
    {
        return MenuAccess::FEATURES[$feature]['label'] ?? $feature;
    }

    /**
     * Jenis data (morph) milik fitur yang dimatikan, untuk menyaring kotak persetujuan.
     *
     * @return list<string>
     */
    public static function disabledMorphTypes(): array
    {
        return collect(self::disabled())
            ->flatMap(fn (string $feature): array => MenuAccess::FEATURES[$feature]['models'])
            ->map(fn (string $class): string => (new $class)->getMorphClass())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Menyimpan daftar fitur yang aktif. Setiap fitur yang berubah dicatat sendiri di Riwayat Perubahan dengan namanya.
     *
     * @param  list<string>  $enabledFeatures
     */
    public static function save(array $enabledFeatures): void
    {
        $before = self::disabled();
        $after = array_values(array_diff(array_keys(MenuAccess::FEATURES), $enabledFeatures));

        if ($before === $after) {
            return;
        }

        // Disimpan langsung (bukan Setting::put) agar Riwayat Perubahan berisi nama fitur, bukan daftar kunci.
        Setting::query()->updateOrCreate(['key' => self::SETTING_KEY], ['value' => $after]);

        foreach (array_keys(MenuAccess::FEATURES) as $feature) {
            $wasOn = ! in_array($feature, $before, true);
            $isOn = ! in_array($feature, $after, true);

            if ($wasOn === $isOn) {
                continue;
            }

            activity(Setting::LOG_NAME)
                ->event('updated')
                ->withProperties([
                    'attributes' => ['value' => $isOn ? 'Aktif' : 'Nonaktif'],
                    'old' => ['value' => $wasOn ? 'Aktif' : 'Nonaktif'],
                ])
                ->log('Fitur Aktif: '.self::label($feature));
        }
    }
}
