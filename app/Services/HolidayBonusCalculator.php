<?php

namespace App\Services;

use App\Enums\EmploymentType;
use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * THR keagamaan sesuai Permenaker 6/2016:
 * - masa kerja 12 bulan atau lebih: 1 bulan upah (gaji pokok + tunjangan tetap);
 * - masa kerja 1 sampai kurang dari 12 bulan: masa kerja / 12 × 1 bulan upah;
 * - Harian Lepas: total upah 12 bulan terakhir ÷ 12 (sama dengan rata-rata upah sebulan × masa kerja / 12).
 */
class HolidayBonusCalculator
{
    /**
     * Pilihan hari raya keagamaan yang umum di Indonesia.
     *
     * @var list<string>
     */
    public const HOLIDAYS = ['Idul Fitri', 'Natal', 'Nyepi', 'Waisak', 'Imlek'];

    /**
     * @return array{amount: int, months: int, note: string|null}
     */
    public function calculate(Employee $employee, EmployeePayrollProfile $profile, PayrollRun $run): array
    {
        /** @var CarbonImmutable $holiday */
        $holiday = $run->holiday_date;

        if ($employee->join_date === null) {
            return ['amount' => 0, 'months' => 0, 'note' => 'THR belum dihitung: tanggal masuk karyawan kosong.'];
        }

        $months = $employee->join_date->greaterThan($holiday) ? 0 : (int) floor($employee->join_date->diffInMonths($holiday));
        $minimum = (int) Setting::get('thr.min_service_months');

        if ($months < $minimum) {
            return ['amount' => 0, 'months' => $months, 'note' => "Tidak dapat THR: masa kerja kurang dari {$minimum} bulan saat {$run->holiday_name}."];
        }

        $exit = $this->exitNote($employee, $holiday);

        if ($exit !== null) {
            return ['amount' => 0, 'months' => $months, 'note' => $exit];
        }

        if ($run->frequency === PayFrequency::Weekly) {
            $earned = $this->dailyWorkerEarnings($employee, $holiday);
            $amount = intdiv($earned, 12);

            return [
                'amount' => $amount,
                'months' => $months,
                'note' => 'THR Harian Lepas = total upah 12 bulan terakhir Rp'.number_format($earned, 0, ',', '.').' ÷ 12.'
                    .($earned === 0 ? ' Belum ada riwayat upah yang sudah dikonfirmasi; isi THR manual bila perlu.' : ''),
            ];
        }

        $wage = $profile->base_salary + ((bool) Setting::get('thr.include_fixed_allowance') ? $profile->fixed_allowance : 0);

        if ($months >= 12) {
            return ['amount' => $wage, 'months' => $months, 'note' => null];
        }

        return ['amount' => intdiv($wage * $months, 12), 'months' => $months, 'note' => "THR proporsional {$months}/12 bulan karena masa kerja belum 1 tahun."];
    }

    /**
     * Kode penggajian lain dalam 12 bulan terakhir yang sudah memberi THR, supaya tidak dibayar dua kali tanpa sengaja.
     */
    public function previousPayment(Employee $employee, PayrollRun $run): ?string
    {
        return PayrollLine::query()
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
            ->where('payroll_lines.employee_id', $employee->id)
            ->where('payroll_lines.holiday_bonus', '>', 0)
            ->where('payroll_runs.id', '!=', $run->id)
            ->where('payroll_runs.holiday_name', $run->holiday_name)
            ->whereDate('payroll_runs.holiday_date', '>', $run->holiday_date->subMonths(11)->toDateString())
            ->value('payroll_runs.code');
    }

    private function exitNote(Employee $employee, CarbonImmutable $holiday): ?string
    {
        if ($employee->resign_date !== null && $employee->resign_date->lessThan($holiday)) {
            $graceDays = (int) Setting::get('thr.resign_grace_days');
            $isPermanent = $employee->employment_type === EmploymentType::Permanent;

            if (! $isPermanent || $employee->resign_date->lessThan($holiday->subDays($graceDays))) {
                return "Tidak dapat THR: berhenti bekerja {$employee->resign_date->translatedFormat('j F Y')}, sebelum hari raya.";
            }
        }

        if ($employee->employment_type === EmploymentType::Contract && $employee->contract_end_date !== null && $employee->contract_end_date->lessThan($holiday)) {
            return "Tidak dapat THR: kontrak berakhir {$employee->contract_end_date->translatedFormat('j F Y')}, sebelum hari raya.";
        }

        return null;
    }

    private function dailyWorkerEarnings(Employee $employee, CarbonImmutable $holiday): int
    {
        return (int) PayrollLine::query()
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
            ->where('payroll_lines.employee_id', $employee->id)
            ->where('payroll_runs.frequency', PayFrequency::Weekly)
            ->whereIn('payroll_runs.status', [PayrollStatus::Final, PayrollStatus::Paid])
            ->whereDate('payroll_runs.period_end', '>=', $holiday->subYear()->toDateString())
            ->whereDate('payroll_runs.period_end', '<', $holiday->toDateString())
            ->sum('payroll_lines.base_pay');
    }
}
