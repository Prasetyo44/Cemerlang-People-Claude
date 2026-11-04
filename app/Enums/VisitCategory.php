<?php

namespace App\Enums;

use App\Models\Employee;
use Filament\Support\Contracts\HasLabel;

/**
 * Kelompok kunjungan customer / dinas luar. Detail formulir Teknisi Cat/Tinta belum ditentukan, jadi masih memakai formulir dasar.
 */
enum VisitCategory: string implements HasLabel
{
    case SalesRetail = 'sales_retail';
    case SalesIndustry = 'sales_industri';
    case PaintTechnician = 'teknisi_cat';
    case InkTechnician = 'teknisi_tinta';
    case General = 'umum';

    public function getLabel(): string
    {
        return match ($this) {
            self::SalesRetail => 'Sales Retail',
            self::SalesIndustry => 'Sales Industri',
            self::PaintTechnician => 'Teknisi Cat',
            self::InkTechnician => 'Teknisi Tinta',
            self::General => 'Kunjungan Umum',
        };
    }

    /**
     * Kunjungan sales (Retail maupun Industri) wajib mencatat kegiatan: penagihan, orderan, komplain, dll.
     */
    public function isSales(): bool
    {
        return in_array($this, [self::SalesRetail, self::SalesIndustry], true);
    }

    /**
     * Pilihan awal di aplikasi, ditebak dari nama departemen dan jabatan karyawan. Karyawan tetap bisa menggantinya.
     */
    public static function guessFor(Employee $employee): self
    {
        $text = mb_strtolower($employee->department?->name.' '.$employee->position?->name);

        return match (true) {
            str_contains($text, 'retail') => self::SalesRetail,
            str_contains($text, 'industri') => self::SalesIndustry,
            str_contains($text, 'teknisi') && str_contains($text, 'cat') => self::PaintTechnician,
            str_contains($text, 'teknisi') && str_contains($text, 'tinta') => self::InkTechnician,
            default => self::General,
        };
    }
}
