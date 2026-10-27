<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jenis pengajuan yang melewati mesin approval. Aturan alurnya diatur per jenis di menu Alur Approval.
 */
enum RequestKind: string implements HasLabel
{
    case Leave = 'cuti';
    case Permission = 'izin';
    case Sick = 'sakit';
    case FieldDuty = 'dinas_luar';
    case AttendanceCorrection = 'koreksi_absensi';
    case Overtime = 'lembur';
    case Reimbursement = 'reimburse';

    public function getLabel(): string
    {
        return match ($this) {
            self::Leave => 'Cuti',
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
            self::FieldDuty => 'Dinas Luar',
            self::AttendanceCorrection => 'Koreksi Absensi',
            self::Overtime => 'Lembur (SPL)',
            self::Reimbursement => 'Reimbursement',
        };
    }

    /**
     * Jenis yang disimpan di tabel pengajuan absen (employee_requests).
     *
     * @return list<self>
     */
    public static function absenceKinds(): array
    {
        return [self::Leave, self::Permission, self::Sick, self::FieldDuty, self::AttendanceCorrection];
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::Leave => 'CT',
            self::Permission => 'IZ',
            self::Sick => 'SK',
            self::FieldDuty => 'DL',
            self::AttendanceCorrection => 'KA',
            self::Overtime => 'SPL',
            self::Reimbursement => 'RB',
        };
    }
}
