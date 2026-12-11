<?php

namespace App\Console\Commands;

use App\Services\EmployeeMovementService;
use App\Services\FeatureSwitch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tiap malam: ubah jabatan/departemen/cabang/atasan karyawan yang SK mutasi atau promosinya berlaku hari ini.
 */
#[Signature('mutasi:berlakukan')]
#[Description('Berlakukan mutasi/promosi yang sudah disetujui dan tanggalnya sudah tiba')]
class ApplyEmployeeMovements extends Command
{
    public function handle(EmployeeMovementService $service): int
    {
        if (! FeatureSwitch::isEnabled('movements')) {
            $this->info('Fitur mutasi & promosi dimatikan.');

            return self::SUCCESS;
        }

        $this->info($service->applyDue().' mutasi/promosi diberlakukan.');

        return self::SUCCESS;
    }
}
