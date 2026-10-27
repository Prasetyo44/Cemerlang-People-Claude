<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kelompok jenis ketidakhadiran. Menentukan status absensi yang ditulis setelah pengajuan disetujui.
 */
enum LeaveCategory: string implements HasLabel
{
    case Leave = 'cuti';
    case Permission = 'izin';
    case Sick = 'sakit';
    case FieldDuty = 'dinas_luar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Leave => 'Cuti',
            self::Permission => 'Izin',
            self::Sick => 'Sakit',
            self::FieldDuty => 'Dinas Luar',
        };
    }

    public function attendanceStatus(): AttendanceStatus
    {
        return match ($this) {
            self::Leave => AttendanceStatus::Leave,
            self::Permission => AttendanceStatus::Permission,
            self::Sick => AttendanceStatus::Sick,
            self::FieldDuty => AttendanceStatus::FieldDuty,
        };
    }

    public function requestKind(): RequestKind
    {
        return match ($this) {
            self::Leave => RequestKind::Leave,
            self::Permission => RequestKind::Permission,
            self::Sick => RequestKind::Sick,
            self::FieldDuty => RequestKind::FieldDuty,
        };
    }
}
