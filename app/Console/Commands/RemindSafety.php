<?php

namespace App\Console\Commands;

use App\Services\FeatureSwitch;
use App\Services\SafetyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pengingat pagi untuk petugas K3 tentang APD karyawan yang perlu diganti.
 */
#[Signature('k3:ingatkan')]
#[Description('Ingatkan petugas K3 tentang APD yang perlu diganti')]
class RemindSafety extends Command
{
    public function handle(SafetyService $service): int
    {
        if (! FeatureSwitch::isEnabled('safety')) {
            $this->info('Fitur K3 dimatikan.');

            return self::SUCCESS;
        }

        $this->info($service->sendPpeReminders().' APD perlu diganti.');

        return self::SUCCESS;
    }
}
