<?php

namespace App\Console\Commands;

use App\Filament\Pages\DailyWorkerRecap;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\DailyWorkerPay;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Pagi hari lapor (bawaan Kamis): ingatkan HRD untuk melaporkan upah Harian Lepas minggu lalu ke Finance.
 */
#[Signature('harian-lepas:ingatkan')]
#[Description('Ingatkan HRD melaporkan rekap upah Harian Lepas ke Finance')]
class RemindDailyWorkerReport extends Command
{
    public function handle(DailyWorkerPay $days): int
    {
        $today = CarbonImmutable::today();

        if (! $days->isReportDay($today)) {
            $this->info('Hari ini bukan hari lapor Harian Lepas.');

            return self::SUCCESS;
        }

        $start = $days->lastClosedPeriodStart($today);
        $end = $days->periodEnd($start);
        $workers = $days->employees($start, $end)->count();

        if ($workers === 0) {
            $this->info('Tidak ada karyawan Harian Lepas.');

            return self::SUCCESS;
        }

        $pending = $days->pendingDecisions($start, $end)->count();
        $body = "{$workers} karyawan HL, periode ".$start->translatedFormat('j M').' – '.$end->translatedFormat('j M Y').'. Transfer '.$days->payDateFor($end)->translatedFormat('l, j F Y').'.'
            .($pending > 0 ? " {$pending} cuti/izin masih menunggu keputusan dibayar atau tidak." : '');

        Notification::send(
            User::role(User::ROLE_HRD)->where('is_active', true)->get(),
            new ActivityNotice('Laporkan upah Harian Lepas ke Finance', $body, DailyWorkerRecap::getUrl(['week' => $start->toDateString()]), 'heroicon-o-calendar-days', $pending > 0 ? 'warning' : 'info'),
        );

        $this->info("Pengingat dikirim untuk {$workers} karyawan HL.");

        return self::SUCCESS;
    }
}
