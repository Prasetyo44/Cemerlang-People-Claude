<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jenis dokumen karyawan yang disimpan HRD.
 */
enum DocumentType: string implements HasLabel
{
    case Ktp = 'ktp';
    case Kk = 'kk';
    case Npwp = 'npwp';
    case BpjsKesehatan = 'bpjs_kesehatan';
    case BpjsKetenagakerjaan = 'bpjs_ketenagakerjaan';
    case Contract = 'kontrak';
    case Diploma = 'ijazah';
    case DrivingLicense = 'sim';
    case Certificate = 'sertifikat';
    case Other = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ktp => 'KTP',
            self::Kk => 'Kartu Keluarga',
            self::Npwp => 'NPWP',
            self::BpjsKesehatan => 'BPJS Kesehatan',
            self::BpjsKetenagakerjaan => 'BPJS Ketenagakerjaan',
            self::Contract => 'Kontrak kerja',
            self::Diploma => 'Ijazah',
            self::DrivingLicense => 'SIM',
            self::Certificate => 'Sertifikat / lisensi',
            self::Other => 'Lainnya',
        };
    }
}
