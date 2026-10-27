<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Cara menentukan siapa yang menyetujui satu tahap approval.
 */
enum ApproverType: string implements HasLabel
{
    /** Atasan langsung pemohon. */
    case Supervisor = 'atasan';

    /** Naik dari atasan langsung sampai bertemu jabatan minimal tertentu, misalnya GM/Direksi. */
    case FirstSupervisorAtLevel = 'atasan_minimal_jenjang';

    /** Setiap atasan dalam rantai sampai jenjang tertentu, satu tahap per orang. */
    case SupervisorChainToLevel = 'rantai_atasan';

    /** Siapa saja yang punya peran ini, misalnya HRD. */
    case Role = 'peran';

    /** Karyawan tertentu. */
    case Employee = 'karyawan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Supervisor => 'Atasan langsung',
            self::FirstSupervisorAtLevel => 'Atasan pertama dengan jenjang minimal',
            self::SupervisorChainToLevel => 'Semua atasan berjenjang sampai jenjang',
            self::Role => 'Peran (misal HRD)',
            self::Employee => 'Karyawan tertentu',
        };
    }
}
