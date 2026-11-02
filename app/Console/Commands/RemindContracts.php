<?php

namespace App\Console\Commands;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Pengingat harian untuk HRD (dan atasan langsung):
 * kontrak kerja yang habis 30/7/1 hari lagi, masa percobaan yang selesai 7 hari lagi,
 * dan dokumen (SIM, sertifikat, dll) yang habis berlaku 30/7 hari lagi.
 */
#[Signature('kontrak:ingatkan')]
#[Description('Ingatkan HRD tentang kontrak, masa percobaan, dan dokumen yang akan habis')]
class RemindContracts extends Command
{
    /** @var list<int> */
    public const CONTRACT_DAYS = [30, 7, 1];

    /** @var list<int> */
    public const DOCUMENT_DAYS = [30, 7];

    public const PROBATION_DAYS = 7;

    public function handle(): int
    {
        $today = CarbonImmutable::today();
        $hrd = User::role(User::ROLE_HRD)->where('is_active', true)->get();
        $sent = 0;

        $activeEmployees = fn () => Employee::query()->where('is_active', true)->with('supervisor.user');

        foreach (self::CONTRACT_DAYS as $days) {
            $activeEmployees()->whereDate('contract_end_date', $today->addDays($days))->each(function (Employee $employee) use ($days, $hrd, &$sent): void {
                $this->notify($this->withSupervisor($hrd, $employee), new ActivityNotice(
                    "Kontrak {$employee->name} habis {$days} hari lagi",
                    'Kontrak berakhir '.$employee->contract_end_date->translatedFormat('j F Y').'. Putuskan perpanjangan, pengangkatan, atau selesai.',
                    EmployeeResource::getUrl('view', ['record' => $employee]),
                    'heroicon-o-document-text',
                    $days <= 7 ? 'danger' : 'warning',
                ));
                $sent++;
            });
        }

        $activeEmployees()->whereDate('probation_end_date', $today->addDays(self::PROBATION_DAYS))->each(function (Employee $employee) use ($hrd, &$sent): void {
            $this->notify($this->withSupervisor($hrd, $employee), new ActivityNotice(
                "Masa percobaan {$employee->name} selesai ".self::PROBATION_DAYS.' hari lagi',
                'Selesai '.$employee->probation_end_date->translatedFormat('j F Y').'. Siapkan evaluasi untuk keputusan lanjut atau tidak.',
                EmployeeResource::getUrl('view', ['record' => $employee]),
                'heroicon-o-academic-cap',
                'warning',
            ));
            $sent++;
        });

        foreach (self::DOCUMENT_DAYS as $days) {
            EmployeeDocument::query()
                ->whereDate('expires_on', $today->addDays($days))
                ->whereHas('employee', fn ($query) => $query->where('is_active', true))
                ->with('employee')
                ->each(function (EmployeeDocument $document) use ($days, $hrd, &$sent): void {
                    $this->notify($hrd, new ActivityNotice(
                        "{$document->type->getLabel()} {$document->employee->name} habis {$days} hari lagi",
                        'Berlaku sampai '.$document->expires_on->translatedFormat('j F Y').'. Minta karyawan memperbarui dan unggah dokumen barunya.',
                        EmployeeResource::getUrl('view', ['record' => $document->employee]),
                        'heroicon-o-identification',
                        'warning',
                    ));
                    $sent++;
                });
        }

        $this->info("{$sent} pengingat kontrak/dokumen dikirim.");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, User>  $hrd
     * @return Collection<int, User>
     */
    private function withSupervisor(Collection $hrd, Employee $employee): Collection
    {
        $supervisorUser = $employee->supervisor?->user;

        return $supervisorUser !== null && $supervisorUser->is_active ? $hrd->concat([$supervisorUser])->unique('id') : $hrd;
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function notify(Collection $users, ActivityNotice $notice): void
    {
        Notification::send($users, $notice);
    }
}
