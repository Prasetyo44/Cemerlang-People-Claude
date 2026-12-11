<?php

namespace App\Console\Commands;

use App\Services\FeatureSwitch;
use App\Services\TrainingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pengingat pagi untuk peserta pelatihan yang akan mulai (berapa hari sebelumnya diatur di Pengaturan Umum).
 */
#[Signature('pelatihan:ingatkan')]
#[Description('Ingatkan peserta pelatihan yang akan segera mulai')]
class RemindTrainings extends Command
{
    public function handle(TrainingService $service): int
    {
        if (! FeatureSwitch::isEnabled('training')) {
            $this->info('Fitur pelatihan dimatikan.');

            return self::SUCCESS;
        }

        $this->info($service->sendReminders().' pelatihan diingatkan.');

        return self::SUCCESS;
    }
}
