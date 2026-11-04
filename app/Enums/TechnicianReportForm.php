<?php

namespace App\Enums;

use App\Models\Employee;
use App\Models\Setting;
use Filament\Support\Contracts\HasLabel;

/**
 * Formulir laporan kunjungan teknisi. Isi dan tampilan cetaknya mengikuti formulir kertas perusahaan:
 * Teknisi Cat = FR-CAT-TS-01 "Laporan Kunjungan Teknisi", Teknisi Tinta = FR-INK-TS-03 "Customer Visit Report".
 */
enum TechnicianReportForm: string implements HasLabel
{
    case Paint = 'cat';
    case Ink = 'tinta';

    /** Jumlah baris "Unit Printing" di tabel trial formulir tinta. */
    public const INK_UNIT_ROWS = 9;

    /**
     * Isian ukuran di formulir cat, urut sesuai kolom kiri lalu kanan di kertas.
     *
     * @var array<string, string>
     */
    public const PAINT_MEASUREMENTS = [
        'visco_base' => 'Visco Base',
        'sg' => 'Sg.',
        'nv' => 'NV',
        'gloss' => 'Gloss (60µ)',
        'fines' => 'Fines',
        'concrete_test' => 'Concrete Test',
        'mc_floor' => 'MC Floor',
        'thickness' => 'Ketebalan',
        'area' => 'Luas',
        'color' => 'Warna',
    ];

    /**
     * Isian bagian TRIAL di formulir tinta.
     *
     * @var array<string, string>
     */
    public const INK_TRIAL_FIELDS = [
        'machine' => 'Machine',
        'speed' => 'Speed',
        'film' => 'Film',
        'ink_type' => 'Ink Type',
        'foreman' => 'Foremen',
        'checker' => 'Checker',
        'time' => 'Time',
        'running_meter' => 'Running Meter',
    ];

    /**
     * Kolom tabel Unit Printing di formulir tinta.
     *
     * @var array<string, string>
     */
    public const INK_UNIT_COLUMNS = [
        'unit' => 'Unit Printing',
        'temp' => 'Temp.',
        'viscosity' => 'Ink Viscosity',
        'solvent_reducer' => 'Solvent Reducer',
        'hardener' => 'Hardener',
        'pressure_furnish_roll' => 'Pressure Furnish Roll',
        'pressure_doctor_blade' => 'Pressure D. Blade',
        'pressure_impression_roll' => 'Pressure Imp. Roll',
        'batch_number' => 'Batch Number',
    ];

    /**
     * Isian di bawah tabel Unit Printing formulir tinta.
     *
     * @var array<string, string>
     */
    public const INK_LOT_FIELDS = [
        'lot_medium' => 'No.Lot. Medium',
        'lot_hardener' => 'No.Lot. Hardener',
        'solvent' => 'Solvent',
    ];

    public function getLabel(): string
    {
        return match ($this) {
            self::Paint => 'Teknisi Cat',
            self::Ink => 'Teknisi Tinta',
        };
    }

    /**
     * Judul besar di kepala formulir.
     */
    public function title(): string
    {
        return match ($this) {
            self::Paint => 'LAPORAN KUNJUNGAN TEKNISI',
            self::Ink => 'CUSTOMER VISIT REPORT',
        };
    }

    /**
     * Tujuan kunjungan yang ada di formulir ini, sesuai urutan di kertas.
     *
     * @return list<TechnicianVisitPurpose>
     */
    public function purposes(): array
    {
        return match ($this) {
            self::Paint => TechnicianVisitPurpose::cases(),
            self::Ink => [TechnicianVisitPurpose::Trial, TechnicianVisitPurpose::Supervision, TechnicianVisitPurpose::Complaint],
        };
    }

    /**
     * Tulisan tujuan kunjungan seperti tercetak di formulir.
     */
    public function purposeLabel(TechnicianVisitPurpose $purpose): string
    {
        return match ($this) {
            self::Paint => $purpose->getLabel(),
            self::Ink => $purpose === TechnicianVisitPurpose::Complaint ? 'HANDLE COMPLAIN' : mb_strtoupper($purpose->getLabel()),
        };
    }

    public function hasConclusion(): bool
    {
        return $this === self::Paint;
    }

    public function settingKey(): string
    {
        return 'technician_report.'.$this->value;
    }

    /**
     * Nomor dokumen, revisi, dan tanggal terbit di kepala formulir. Bisa diubah Tim IT di Pengaturan Umum bila formulir direvisi.
     *
     * @return array{document_no: string, revision: string, issued_on: string}
     */
    public function documentInfo(): array
    {
        $defaults = Setting::DEFAULTS[$this->settingKey()];
        $stored = Setting::get($this->settingKey());

        return [
            'document_no' => (string) (($stored['document_no'] ?? '') ?: $defaults['document_no']),
            'revision' => (string) (($stored['revision'] ?? '') ?: $defaults['revision']),
            'issued_on' => (string) (($stored['issued_on'] ?? '') ?: $defaults['issued_on']),
        ];
    }

    /**
     * Aturan validasi isian khusus formulir (kolom "details"), dipakai aplikasi Android dan website.
     *
     * @return array<string, array<int, string>>
     */
    public function detailRules(): array
    {
        $text = ['nullable', 'string', 'max:100'];

        return match ($this) {
            self::Paint => [
                'details' => ['nullable', 'array'],
                'details.sj_no' => $text,
                'details.sps_no' => $text,
                ...collect(self::PAINT_MEASUREMENTS)->mapWithKeys(fn (string $label, string $key): array => ["details.{$key}" => $text])->all(),
            ],
            self::Ink => [
                'details' => ['nullable', 'array'],
                ...collect(self::INK_TRIAL_FIELDS + self::INK_LOT_FIELDS)->mapWithKeys(fn (string $label, string $key): array => ["details.{$key}" => $text])->all(),
                'details.units' => ['nullable', 'array', 'max:'.self::INK_UNIT_ROWS],
                ...collect(self::INK_UNIT_COLUMNS)->mapWithKeys(fn (string $label, string $key): array => ["details.units.*.{$key}" => ['nullable', 'string', 'max:60']])->all(),
            ],
        };
    }

    /**
     * Membuang isian yang bukan milik formulir ini dan merapikan baris unit printing (maksimal 9, baris kosong dibuang).
     *
     * @param  array<string, mixed>|null  $details
     * @return array<string, mixed>
     */
    public function cleanDetails(?array $details): array
    {
        $details ??= [];
        $clean = fn (mixed $value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;

        if ($this === self::Paint) {
            return collect(['sj_no', 'sps_no', ...array_keys(self::PAINT_MEASUREMENTS)])
                ->mapWithKeys(fn (string $key): array => [$key => $clean($details[$key] ?? null)])
                ->all();
        }

        $units = collect(is_array($details['units'] ?? null) ? $details['units'] : [])
            ->map(fn (mixed $row): array => collect(array_keys(self::INK_UNIT_COLUMNS))
                ->mapWithKeys(fn (string $key): array => [$key => $clean(is_array($row) ? ($row[$key] ?? null) : null)])
                ->all())
            ->filter(fn (array $row): bool => array_filter($row) !== [])
            ->take(self::INK_UNIT_ROWS)
            ->values()
            ->all();

        return [
            ...collect(array_keys(self::INK_TRIAL_FIELDS + self::INK_LOT_FIELDS))
                ->mapWithKeys(fn (string $key): array => [$key => $clean($details[$key] ?? null)])
                ->all(),
            'units' => $units,
        ];
    }

    /**
     * Formulir yang disarankan untuk karyawan, ditebak dari nama departemen dan jabatan.
     * Hasilnya null bila karyawan bukan bagian teknis.
     */
    public static function guessFor(Employee $employee): ?self
    {
        $text = mb_strtolower($employee->department?->name.' '.$employee->position?->name);

        return match (true) {
            str_contains($text, 'tinta') || str_contains($text, 'ink') => self::Ink,
            str_contains($text, 'cat') || str_contains($text, 'paint') => self::Paint,
            default => null,
        };
    }

    /**
     * Karyawan bagian teknis (teknisi, technical, kepala teknisi) mendapat menu laporan teknisi di aplikasi.
     */
    public static function isTechnicalEmployee(Employee $employee): bool
    {
        $text = mb_strtolower($employee->department?->name.' '.$employee->position?->name);

        return str_contains($text, 'teknis') || str_contains($text, 'technic');
    }
}
