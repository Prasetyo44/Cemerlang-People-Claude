<?php

namespace App\Console\Commands;

use App\Services\FeatureSwitch;
use App\Services\SurveyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tiap malam: tutup survei yang tanggal tutupnya sudah lewat.
 */
#[Signature('survei:tutup')]
#[Description('Tutup survei anonim yang tanggal tutupnya sudah lewat')]
class CloseExpiredSurveys extends Command
{
    public function handle(SurveyService $service): int
    {
        if (! FeatureSwitch::isEnabled('surveys')) {
            $this->info('Fitur survei dimatikan.');

            return self::SUCCESS;
        }

        $this->info($service->closeExpired().' survei ditutup.');

        return self::SUCCESS;
    }
}
