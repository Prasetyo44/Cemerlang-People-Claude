<?php

namespace App\Filament\Resources\EmployeeBiodata\Pages;

use App\Filament\Resources\EmployeeBiodata\EmployeeBiodataResource;
use Filament\Resources\Pages\ListRecords;

class ListEmployeeBiodata extends ListRecords
{
    protected static string $resource = EmployeeBiodataResource::class;

    protected ?string $subheading = 'Karyawan mendaftar sendiri dengan NIK dari HRD lalu mengisi biodata. Periksa dan verifikasi di sini; akun daftar sendiri baru bisa memakai menu lain setelah diverifikasi.';
}
