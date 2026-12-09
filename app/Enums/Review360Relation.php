<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Hubungan penilai dengan karyawan yang dinilai. Bobot tiap kelompok diatur Tim IT.
 */
enum Review360Relation: string implements HasLabel
{
    case Supervisor = 'atasan';
    case Peer = 'rekan';
    case Subordinate = 'bawahan';
    case Related = 'terkait';

    public function getLabel(): string
    {
        return match ($this) {
            self::Supervisor => 'Atasan',
            self::Peer => 'Rekan satu tim',
            self::Subordinate => 'Bawahan',
            self::Related => 'Departemen terkait',
        };
    }

    /**
     * Atasan selalu diketahui karyawan, jadi hasilnya boleh tampil walau hanya satu orang.
     * Kelompok lain baru tampil bila jumlah penilainya cukup, supaya tidak bisa ditebak siapa yang menilai.
     */
    public function needsMinimumRaters(): bool
    {
        return $this !== self::Supervisor;
    }
}
