<?php

namespace App\Console\Commands;

use App\Services\EmployeeEvaluationService;
use App\Services\FeatureSwitch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tiap pagi: buat evaluasi untuk atasan bila masa percobaan atau kontrak bawahannya akan berakhir.
 */
#[Signature('evaluasi:buat')]
#[Description('Buat evaluasi masa percobaan / akhir kontrak yang sudah dekat')]
class CreateEmployeeEvaluations extends Command
{
    public function handle(EmployeeEvaluationService $service): int
    {
        if (! FeatureSwitch::isEnabled('evaluations')) {
            $this->info('Fitur evaluasi percobaan & kontrak dimatikan.');

            return self::SUCCESS;
        }

        $this->info($service->createDue().' evaluasi baru dibuat.');

        return self::SUCCESS;
    }
}
