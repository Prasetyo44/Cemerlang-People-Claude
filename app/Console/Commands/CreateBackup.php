<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Membuat cadangan database dan file unggahan. Dijalankan otomatis tiap malam; cadangan lebih dari 14 hari dihapus.
 */
#[Signature('cadangan:buat')]
#[Description('Buat cadangan database dan file unggahan')]
class CreateBackup extends Command
{
    public function handle(BackupService $backups): int
    {
        $name = $backups->create();
        $this->info("Cadangan dibuat: {$name}");

        return self::SUCCESS;
    }
}
