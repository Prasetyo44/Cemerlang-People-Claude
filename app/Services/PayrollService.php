<?php

namespace App\Services;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\PtkpStatus;
use App\Enums\TaxMethod;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\MyPayslips;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Alur penggajian: Direksi membuat periode dan mengisi angka, Direksi lain mengonfirmasi bila slipnya ikut, lalu Finance mencatat pembayaran.
 * Upah mingguan Harian Lepas: HRD (atau Direksi) membuat dan melaporkan ke Finance, Finance transfer di hari bayar.
 */
class PayrollService
{
    public const MAX_MONTHLY_PERIOD_DAYS = 31;

    public function __construct(
        private PayrollCalculator $calculator,
        private PayrollAdjustmentService $adjustments,
        private EmployeeLoanService $loans,
        private DailyWorkerPay $dailyWorkers,
    ) {}

    /**
     * Penggajian bulanan hanya Direksi. Upah mingguan Harian Lepas juga boleh diurus HRD, yang melapor ke Finance.
     */
    public static function canManage(?User $user, PayFrequency $frequency): bool
    {
        if ($user === null) {
            return false;
        }

        return $user->hasRole(User::ROLE_DIRECTOR) || ($frequency === PayFrequency::Weekly && $user->handlesDailyWorkerPay());
    }

    public function create(PayFrequency $frequency, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, CarbonImmutable $payDate, User $actor): PayrollRun
    {
        $this->ensureCanManage($actor, $frequency);

        if ($frequency === PayFrequency::Weekly) {
            if ($periodStart->dayOfWeek !== $this->dailyWorkers->startWeekday()) {
                throw new BusinessRuleException("Periode Harian Lepas dimulai hari {$this->dailyWorkers->startWeekdayName()} dan berakhir hari {$this->dailyWorkers->endWeekdayName()}.");
            }

            $periodEnd = $this->dailyWorkers->periodEnd($periodStart);
        }

        if ($periodEnd->lessThan($periodStart) || (int) $periodStart->startOfDay()->diffInDays($periodEnd->startOfDay()) + 1 > self::MAX_MONTHLY_PERIOD_DAYS) {
            throw new BusinessRuleException('Periode gaji tidak valid. Tanggal akhir harus setelah tanggal awal dan paling lama '.self::MAX_MONTHLY_PERIOD_DAYS.' hari.');
        }

        $overlap = PayrollRun::query()
            ->where('frequency', $frequency)
            ->whereDate('period_start', '<=', $periodEnd)
            ->whereDate('period_end', '>=', $periodStart)
            ->first();

        if ($overlap !== null) {
            throw new BusinessRuleException("Periode ini bertabrakan dengan penggajian {$overlap->code} ({$overlap->periodLabel()}).");
        }

        return DB::transaction(function () use ($frequency, $periodStart, $periodEnd, $payDate, $actor): PayrollRun {
            $run = PayrollRun::create([
                'code' => ($frequency === PayFrequency::Weekly ? 'GJH/' : 'GJ/').$periodStart->format('Ymd'),
                'frequency' => $frequency,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'pay_date' => $payDate,
                'status' => PayrollStatus::Draft,
                'created_by_user_id' => $actor->id,
            ]);

            $this->generate($run, $actor);

            return $run;
        });
    }

    /**
     * Membuat/menyegarkan slip untuk semua karyawan aktif yang punya data gaji dan sesuai jenis periode.
     * Isian Direksi pada slip yang sudah ada dipertahankan.
     *
     * @return array{lines: int, missing_profiles: list<string>}
     */
    public function generate(PayrollRun $run, User $actor): array
    {
        $this->ensureCanManage($actor, $run->frequency);
        $this->ensureDraft($run);

        $employees = Employee::query()
            ->with(['department', 'position', 'payrollProfile'])
            ->where(fn ($query) => $query->whereNull('join_date')->orWhereDate('join_date', '<=', $run->period_end))
            ->where(fn ($query) => $query->whereNull('resign_date')->orWhereDate('resign_date', '>=', $run->period_start))
            ->where(fn ($query) => $query->where('is_active', true)->orWhereNotNull('resign_date'))
            ->get()
            ->filter(fn (Employee $employee): bool => PayFrequency::forEmploymentType($employee->employment_type) === $run->frequency);

        if ($run->frequency === PayFrequency::Weekly) {
            // Harian Lepas tanpa data gaji tetap dibuatkan slip dengan upah bawaan, supaya HRD tidak menunggu Direksi mengisi data gaji.
            $employees->each(fn (Employee $employee) => $employee->payrollProfile ?? $employee->setRelation('payrollProfile', new EmployeePayrollProfile([
                'employee_id' => $employee->id, 'is_included' => true, 'base_salary' => 0, 'daily_wage' => 0, 'fixed_allowance' => 0, 'overtime_hourly_rate' => 0,
                'ptkp_status' => PtkpStatus::Tk0, 'tax_method' => TaxMethod::Ter, 'bpjs_health' => false, 'bpjs_employment' => false, 'bpjs_pension' => false,
            ])));
        }

        $missingProfiles = $employees->filter(fn (Employee $employee): bool => $employee->payrollProfile === null)
            ->map(fn (Employee $employee): string => "{$employee->name} ({$employee->nik})")->values()->all();
        $included = $employees->filter(fn (Employee $employee): bool => $employee->payrollProfile?->is_included === true);

        DB::transaction(function () use ($run, $included): void {
            $run->lines()->whereNotIn('employee_id', $included->pluck('id'))->delete();

            foreach ($included as $employee) {
                $line = $run->lines()->firstOrNew(['employee_id' => $employee->id]);
                $line->setRelation('employee', $employee);
                $this->calculator->fillFromSystem($line, $run, $employee, $employee->payrollProfile);
                $line->save();
                $this->adjustments->apply($line);
                $this->loans->applyToLine($line);
                // Hitung sekali lagi agar catatan hitungan sistem tidak hilang setelah koreksi/kasbon menghitung ulang slip.
                $this->calculator->fillFromSystem($line, $run, $employee, $employee->payrollProfile);
                $line->save();
            }
        });

        return ['lines' => $included->count(), 'missing_profiles' => $missingProfiles];
    }

    /**
     * Menandai periode ini membayar THR hari raya (atau membatalkannya bila tanggal kosong), lalu menghitung ulang semua slip.
     *
     * @return string|null Peringatan bila tanggal bayar terlalu dekat dengan hari raya
     */
    public function setHoliday(PayrollRun $run, ?string $holidayName, ?CarbonImmutable $holidayDate, User $actor): ?string
    {
        $this->ensureCanManage($actor, $run->frequency);
        $this->ensureDraft($run);

        $holidayName = trim((string) $holidayName);

        if ($holidayDate !== null && $holidayName === '') {
            throw new BusinessRuleException('Isi nama hari raya untuk THR.');
        }

        if ($holidayDate !== null && ($holidayDate->lessThan($run->period_start) || $holidayDate->greaterThan($run->period_start->addMonths(3)))) {
            throw new BusinessRuleException('Tanggal hari raya harus di dalam periode gaji ini atau paling lama 3 bulan setelahnya.');
        }

        DB::transaction(function () use ($run, $holidayName, $holidayDate, $actor): void {
            $run->update(['holiday_name' => $holidayDate === null ? null : $holidayName, 'holiday_date' => $holidayDate]);

            if ($holidayDate === null) {
                $run->lines()->update(['holiday_bonus_override' => null]);
            }

            $this->generate($run, $actor);
        });

        $daysBefore = (int) Setting::get('thr.days_before_holiday');

        if ($holidayDate !== null && $run->pay_date->greaterThan($holidayDate->subDays($daysBefore))) {
            return "Tanggal bayar {$run->pay_date->translatedFormat('j F Y')} kurang dari {$daysBefore} hari sebelum {$holidayName}. THR wajib dibayar paling lambat {$daysBefore} hari sebelum hari raya.";
        }

        return null;
    }

    /**
     * Menyimpan THR final banyak slip sekaligus dari halaman THR. Nilai null = kembali ke hitungan sistem.
     * THR Direksi sendiri tidak bisa diubah olehnya; harus Direksi lain.
     *
     * @param  array<int, int|null>  $amounts  id slip => THR final
     * @return int jumlah slip yang berubah
     */
    public function setHolidayBonuses(PayrollRun $run, array $amounts, User $actor): int
    {
        $this->ensureCanManage($actor, $run->frequency);
        $this->ensureDraft($run);

        if ($run->holiday_date === null) {
            throw new BusinessRuleException('Periode ini belum membayar THR. Tekan "Tambah THR" di halaman penggajian dulu.');
        }

        $changed = 0;

        DB::transaction(function () use ($run, $amounts, $actor, &$changed): void {
            foreach ($run->lines()->get() as $line) {
                if (! array_key_exists($line->id, $amounts)) {
                    continue;
                }

                $value = $amounts[$line->id] === null ? null : max(0, (int) $amounts[$line->id]);

                if ($value === $line->holiday_bonus_override) {
                    continue;
                }

                if ($line->employee_id === $actor->employee?->id) {
                    throw new BusinessRuleException('THR Anda sendiri tidak bisa Anda ubah. Minta Direksi lain.');
                }

                $line->update(['holiday_bonus_override' => $value]);
                $changed++;
            }

            $this->generate($run, $actor);
        });

        return $changed;
    }

    /**
     * @param  array{base_pay?: int, extra_allowance?: int, extra_allowance_note?: string|null, deduction?: int, deduction_note?: string|null, cooperative_deduction?: int, pph21_override?: int|null, holiday_bonus_override?: int|null}  $data
     */
    public function updateLine(PayrollLine $line, array $data, User $actor): PayrollLine
    {
        $this->ensureCanManage($actor, $line->payrollRun->frequency);
        $this->ensureDraft($line->payrollRun);

        if ($line->employee_id === $actor->employee?->id) {
            throw new BusinessRuleException('Anda tidak dapat mengubah slip gaji Anda sendiri. Minta Direksi lain.');
        }

        $line->fill(collect($data)->only(['base_pay', 'extra_allowance', 'extra_allowance_note', 'deduction', 'deduction_note', 'cooperative_deduction', 'pph21_override', 'holiday_bonus_override'])->all());
        $notes = [];
        $profile = $line->employee->payrollProfile;

        if ($profile !== null) {
            $this->calculator->applyHolidayBonus($line, $line->payrollRun, $line->employee, $profile, $notes);
        }

        $this->calculator->recalculate($line, $line->payrollRun, $profile, $notes);
        $line->save();

        return $line;
    }

    public function finalize(PayrollRun $run, User $actor): PayrollRun
    {
        $this->ensureCanManage($actor, $run->frequency);
        $this->ensureDraft($run);

        if ($run->frequency === PayFrequency::Weekly) {
            $pending = $this->dailyWorkers->pendingDecisions($run->period_start, $run->period_end);

            if ($pending->isNotEmpty()) {
                throw new BusinessRuleException('Putuskan dulu dibayar atau tidak untuk cuti/izin Harian Lepas: '.$pending->map(fn ($request): string => "{$request->employee->name} ({$request->code})")->implode(', ').'.');
            }
        }

        $lines = $run->lines()->get();

        if ($lines->isEmpty()) {
            throw new BusinessRuleException('Belum ada slip gaji di periode ini.');
        }

        $negative = $lines->filter(fn (PayrollLine $line): bool => $line->net_pay < 0);

        if ($negative->isNotEmpty()) {
            throw new BusinessRuleException('Gaji bersih minus untuk: '.$negative->pluck('employee_name')->implode(', ').'. Perbaiki potongannya dulu.');
        }

        $run->update(['status' => PayrollStatus::Final, 'confirmed_by_user_id' => $actor->id, 'confirmed_at' => now()]);
        $this->loans->settleFromRun($run);

        if ($run->frequency === PayFrequency::Weekly) {
            Notification::send(
                User::role([User::ROLE_FINANCE, User::ROLE_DIRECTOR])->where('is_active', true)->whereKeyNot($actor->id)->get(),
                new ActivityNotice(
                    "Upah Harian Lepas {$run->periodLabel()} siap ditransfer",
                    "Dilaporkan {$actor->name}. {$lines->count()} orang, total Rp".number_format($lines->sum('net_pay'), 0, ',', '.').', transfer '.$run->pay_date->translatedFormat('l, j F Y').'.',
                    PayrollRunResource::getUrl('view', ['record' => $run]),
                    'heroicon-o-banknotes',
                ),
            );
        } else {
            Notification::send(
                User::role(User::ROLE_FINANCE)->where('is_active', true)->get(),
                new ActivityNotice("Penggajian {$run->code} siap dibayar", 'Dikonfirmasi Direksi. Unduh file transfer bank lalu catat pembayarannya.', PayrollRunResource::getUrl('view', ['record' => $run]), 'heroicon-o-banknotes'),
            );
        }
        $this->notifyEmployees($run, 'Slip gaji '.$run->periodLabel().' sudah tersedia', 'Gaji dibayar '.$run->pay_date->translatedFormat('j F Y').'.');

        return $run;
    }

    public function reopen(PayrollRun $run, User $actor): PayrollRun
    {
        $this->ensureCanManage($actor, $run->frequency);

        if ($run->status !== PayrollStatus::Final) {
            throw new BusinessRuleException('Hanya penggajian yang sudah dikonfirmasi dan belum dibayar yang bisa dibuka kembali.');
        }

        $run->update(['status' => PayrollStatus::Draft, 'confirmed_by_user_id' => null, 'confirmed_at' => null]);
        $this->loans->reopenFromRun($run);

        return $run;
    }

    public function markPaid(PayrollRun $run, User $actor, CarbonImmutable $paidOn, string $reference): PayrollRun
    {
        if (! $actor->hasRole(User::ROLE_FINANCE)) {
            throw new BusinessRuleException('Pembayaran gaji hanya dicatat oleh Finance.');
        }

        if ($run->status !== PayrollStatus::Final) {
            throw new BusinessRuleException('Penggajian harus dikonfirmasi Direksi sebelum dibayar.');
        }

        $run->update([
            'status' => PayrollStatus::Paid,
            'paid_by_user_id' => $actor->id,
            'paid_at' => $paidOn,
            'payment_reference' => $reference,
        ]);

        $this->notifyEmployees($run, 'Gaji '.$run->periodLabel().' sudah ditransfer', 'Dibayar '.$paidOn->translatedFormat('j F Y').'.');

        return $run;
    }

    private function notifyEmployees(PayrollRun $run, string $title, string $body): void
    {
        $users = User::query()->where('is_active', true)
            ->whereHas('employee', fn ($query) => $query->whereIn('id', $run->lines()->select('employee_id')))
            ->get();

        Notification::send($users, new ActivityNotice($title, $body, MyPayslips::getUrl(), 'heroicon-o-document-currency-dollar', 'success'));
    }

    private function ensureCanManage(User $actor, PayFrequency $frequency): void
    {
        if (! self::canManage($actor, $frequency)) {
            throw new BusinessRuleException('Penggajian hanya dapat diisi dan dikonfirmasi oleh Direksi. Upah mingguan Harian Lepas juga bisa diurus HRD.');
        }
    }

    private function ensureDraft(PayrollRun $run): void
    {
        if (! $run->isDraft()) {
            throw new BusinessRuleException('Penggajian sudah dikonfirmasi. Buka kembali dulu bila perlu diubah.');
        }
    }
}
