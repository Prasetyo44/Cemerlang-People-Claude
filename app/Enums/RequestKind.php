<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jenis pengajuan yang melewati mesin approval. Fase berikutnya menambah lembur, reimbursement, dan lainnya di sini.
 */
enum RequestKind: string implements HasLabel
{
    case Leave = 'cuti';
    case Permission = 'izin';
    case Sick = 'sakit';
    case FieldDuty = 'dinas_luar';
    case AttendanceCorrection = 'koreksi_absensi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Leave => 'Cuti',
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
            self::FieldDuty => 'Dinas Luar',
            self::AttendanceCorrection => 'Koreksi Absensi',
        };
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::Leave => 'CT',
            self::Permission => 'IZ',
            self::Sick => 'SK',
            self::FieldDuty => 'DL',
            self::AttendanceCorrection => 'KA',
        };
    }
}
