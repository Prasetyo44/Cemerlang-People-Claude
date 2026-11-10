<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Asal angka realisasi: diisi Kepala departemen, atau dihitung otomatis dari data yang sudah ada di aplikasi.
 */
enum KpiSource: string implements HasLabel
{
    case Manual = 'manual';
    case OnTimeRate = 'tepat_waktu';
    case LateCount = 'terlambat';
    case AbsentDays = 'alpa';
    case OvertimeHours = 'jam_lembur';
    case CustomerVisits = 'kunjungan';
    case CustomerOrders = 'order_kunjungan';
    case TechnicianReports = 'laporan_teknisi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Diisi Kepala departemen',
            self::OnTimeRate => 'Otomatis: % hadir tepat waktu',
            self::LateCount => 'Otomatis: jumlah terlambat',
            self::AbsentDays => 'Otomatis: jumlah hari alpa',
            self::OvertimeHours => 'Otomatis: jam lembur (SPL)',
            self::CustomerVisits => 'Otomatis: jumlah kunjungan customer',
            self::CustomerOrders => 'Otomatis: kunjungan yang dapat order',
            self::TechnicianReports => 'Otomatis: laporan kunjungan teknisi',
        };
    }

    public function isAutomatic(): bool
    {
        return $this !== self::Manual;
    }

    /**
     * Satuan dan arah bawaan untuk sumber otomatis.
     *
     * @return array{0: string, 1: KpiDirection}|null
     */
    public function defaults(): ?array
    {
        return match ($this) {
            self::Manual => null,
            self::OnTimeRate => ['%', KpiDirection::Higher],
            self::LateCount => ['kali', KpiDirection::Lower],
            self::AbsentDays => ['hari', KpiDirection::Lower],
            self::OvertimeHours => ['jam', KpiDirection::Lower],
            self::CustomerVisits => ['kunjungan', KpiDirection::Higher],
            self::CustomerOrders => ['order', KpiDirection::Higher],
            self::TechnicianReports => ['laporan', KpiDirection::Higher],
        };
    }
}
