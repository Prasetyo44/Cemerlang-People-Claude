<?php

namespace App\Console\Commands;

use App\Services\EmployeeExitService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tiap malam: karyawan yang proses keluarnya selesai dan hari kerja terakhirnya sudah lewat dinonaktifkan,
 * akun web dan aplikasi HP-nya ikut keluar.
 */
#[Signature('karyawan:nonaktifkan-keluar')]
#[Description('Nonaktifkan karyawan yang hari kerja terakhirnya sudah lewat')]
class DeactivateExitedEmployees extends Command
{
    public function handle(EmployeeExitService $exits): int
    {
        $count = $exits->deactivateDue();
        $this->info("{$count} karyawan dinonaktifkan.");

        return self::SUCCESS;
    }
}
