<?php

namespace App\Services;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\TaxMethod;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\OvertimeParticipant;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Setting;

/**
 * Menghitung isi slip gaji: gaji pokok/upah harian, tunjangan, lembur, uang makan, BPJS, PPh 21, dan gaji bersih.
 */
class PayrollCalculator
{
    public function __construct(private Pph21Calculator $tax, private DailyWorkerPay $dailyWorkers, private HolidayBonusCalculator $holidayBonus) {}

    /**
     * Mengisi bagian slip yang berasal dari sistem (data gaji, absensi, lembur), lalu menghitung ulang potongan dan total.
     * Isian Direksi (tunjangan tambahan, potongan, koperasi, PPh 21 manual) tidak diubah.
     */
    public function fillFromSystem(PayrollLine $line, PayrollRun $run, Employee $employee, EmployeePayrollProfile $profile): void
    {
        $notes = [];

        $line->fill([
            'employee_nik' => $employee->nik,
            'employee_name' => $employee->name,
            'department_name' => $employee->department?->name,
            'position_name' => $employee->position?->name,
            'bank_account_number' => $profile->bank_account_number,
            'bank_account_name' => $profile->bank_account_name,
            'ptkp_status' => $profile->ptkp_status,
            'tax_method' => $profile->tax_method,
            'fixed_allowance' => $profile->fixed_allowance,
        ]);

        if ($run->frequency === PayFrequency::Weekly) {
            $summary = $this->dailyWorkers->summarize($employee, $run->period_start, $run->period_end);

            $line->days_worked = $summary['paid_days'];
            $line->base_pay = $summary['paid_days'] * $this->dailyWorkers->wageFor($profile);

            if ($profile->daily_wage === 0) {
                $notes[] = 'Upah memakai tarif bawaan Rp'.number_format($this->dailyWorkers->defaultWage(), 0, ',', '.').'/hari.';
            }

            $dayNote = $this->dailyWorkers->note($summary);

            if ($dayNote !== '') {
                $notes[] = $dayNote;
            }
        } else {
            $periodDays = $run->period_start->diffInDays($run->period_end) + 1;
            $from = $employee->join_date !== null && $employee->join_date->greaterThan($run->period_start) ? $employee->join_date : $run->period_start;
            $until = $employee->resign_date !== null && $employee->resign_date->lessThan($run->period_end) ? $employee->resign_date : $run->period_end;
            $activeDays = max(0, (int) $from->diffInDays($until) + 1);

            $line->days_worked = $activeDays;
            $line->base_pay = $activeDays >= $periodDays ? $profile->base_salary : intdiv($profile->base_salary * $activeDays, $periodDays);

            if ($activeDays < $periodDays) {
                $notes[] = "Gaji pokok dihitung {$activeDays}/{$periodDays} hari karena masuk/keluar di tengah periode.";
            }
        }

        $overtime = OvertimeParticipant::totalsFor($employee->id, $run->period_start, $run->period_end, $profile->overtime_hourly_rate);

        $line->overtime_hours = $overtime['weighted_hours'];
        $line->overtime_pay = $overtime['pay'];
        $line->meal_allowance = $overtime['meal_allowance'];

        if ($overtime['employee_rate_hours'] > 0 && $profile->overtime_hourly_rate === 0) {
            $notes[] = 'Ada lembur tetapi tarif lembur per jam belum diisi di data gaji.';
        }

        $this->applyHolidayBonus($line, $run, $employee, $profile, $notes);

        $this->recalculate($line, $run, $profile, $notes);
    }

    /**
     * Menghitung BPJS, PPh 21, dan total dari angka yang sudah ada di slip.
     *
     * @param  list<string>  $notes
     */
    public function recalculate(PayrollLine $line, PayrollRun $run, ?EmployeePayrollProfile $profile = null, array $notes = []): void
    {
        $profile ??= $line->employee->payrollProfile;

        $this->applyBpjs($line, $run, $profile, $notes);

        $line->gross_pay = $line->base_pay + $line->fixed_allowance + $line->extra_allowance + $line->overtime_pay + $line->meal_allowance + $line->holiday_bonus + $line->adjustment_addition;
        $line->taxable_gross = $line->gross_pay + $line->bpjs_health_company + $line->bpjs_jkk_company + $line->bpjs_jkm_company;

        $this->applyTax($line, $run, $notes);

        $line->net_pay = $line->gross_pay - $line->totalDeductions();

        if ($line->net_pay < 0) {
            $notes[] = 'Potongan lebih besar dari pendapatan. Periksa potongan sebelum konfirmasi.';
        }

        if (blank($line->bank_account_number) && $line->net_pay > 0) {
            $notes[] = 'Rekening BCA belum diisi; slip ini tidak ikut file transfer BCA.';
        }

        $line->calculation_note = $notes === [] ? null : implode(' ', $notes);
    }

    /**
     * THR dihitung otomatis bila periode ini membayar THR hari raya. Nominal yang diisi Direksi di slip (termasuk 0) dipakai apa adanya.
     *
     * @param  list<string>  $notes
     */
    public function applyHolidayBonus(PayrollLine $line, PayrollRun $run, Employee $employee, EmployeePayrollProfile $profile, array &$notes): void
    {
        if ($run->holiday_date === null) {
            $line->holiday_bonus = 0;
            $line->holiday_bonus_override = null;

            return;
        }

        $result = $this->holidayBonus->calculate($employee, $profile, $run);

        if ($result['note'] !== null) {
            $notes[] = $result['note'];
        }

        if ($line->holiday_bonus_override !== null) {
            $notes[] = 'THR diisi manual Direksi (hitungan sistem Rp'.number_format($result['amount'], 0, ',', '.').').';
        }

        $line->holiday_bonus = $line->holiday_bonus_override ?? $result['amount'];

        if ($line->holiday_bonus > 0) {
            $previous = $this->holidayBonus->previousPayment($employee, $run);

            if ($previous !== null) {
                $notes[] = "Perhatian: THR {$run->holiday_name} sudah dibayar di penggajian {$previous}.";
            }
        }
    }

    /**
     * @param  list<string>  $notes
     */
    private function applyBpjs(PayrollLine $line, PayrollRun $run, ?EmployeePayrollProfile $profile, array &$notes): void
    {
        foreach (['bpjs_health_employee', 'bpjs_jht_employee', 'bpjs_jp_employee', 'bpjs_health_company', 'bpjs_jht_company', 'bpjs_jp_company', 'bpjs_jkk_company', 'bpjs_jkm_company'] as $column) {
            $line->{$column} = 0;
        }

        if ($profile === null) {
            return;
        }

        $enrolled = $profile->bpjs_health || $profile->bpjs_employment || $profile->bpjs_pension;

        if ($run->frequency === PayFrequency::Weekly) {
            if ($enrolled) {
                $notes[] = 'BPJS Harian Lepas tidak dihitung otomatis; isi lewat potongan bila ada.';
            }

            return;
        }

        $wage = $line->base_pay + $line->fixed_allowance;
        $percent = fn (int $base, string $key): int => (int) round($base * (float) Setting::get("payroll.{$key}") / 100);

        if ($profile->bpjs_health) {
            $healthBase = min($wage, (int) Setting::get('payroll.bpjs_health_wage_cap'));
            $line->bpjs_health_company = $percent($healthBase, 'bpjs_health_company_rate');
            $line->bpjs_health_employee = $percent($healthBase, 'bpjs_health_employee_rate');
        }

        if ($profile->bpjs_employment) {
            $line->bpjs_jht_company = $percent($wage, 'bpjs_jht_company_rate');
            $line->bpjs_jht_employee = $percent($wage, 'bpjs_jht_employee_rate');
            $line->bpjs_jkk_company = $percent($wage, 'bpjs_jkk_rate');
            $line->bpjs_jkm_company = $percent($wage, 'bpjs_jkm_rate');
        }

        if ($profile->bpjs_pension) {
            $pensionBase = min($wage, (int) Setting::get('payroll.bpjs_jp_wage_cap'));
            $line->bpjs_jp_company = $percent($pensionBase, 'bpjs_jp_company_rate');
            $line->bpjs_jp_employee = $percent($pensionBase, 'bpjs_jp_employee_rate');
        }
    }

    /**
     * @param  list<string>  $notes
     */
    private function applyTax(PayrollLine $line, PayrollRun $run, array &$notes): void
    {
        $line->ter_rate = null;

        if ($line->tax_method === TaxMethod::None) {
            $line->pph21 = 0;

            return;
        }

        if ($line->pph21_override !== null) {
            $line->pph21 = $line->pph21_override;

            return;
        }

        if ($line->tax_method === TaxMethod::Manual) {
            $line->pph21 = 0;
            $notes[] = 'PPh 21 manual belum diisi Direksi.';

            return;
        }

        if ($run->frequency === PayFrequency::Weekly) {
            // THR tidak ikut dirata-rata per hari agar upah harian tidak terlihat naik dan terkena pajak harian.
            $dailyTax = $this->tax->daily($line->taxable_gross - $line->holiday_bonus, $line->days_worked);

            if ($dailyTax !== null) {
                $line->pph21 = $dailyTax;

                if ($line->holiday_bonus > 0) {
                    $notes[] = 'PPh 21 atas THR Harian Lepas tidak dihitung otomatis; isi PPh 21 manual bila perlu.';
                }

                return;
            }

            $notes[] = 'Upah harian di atas Rp2.500.000; PPh 21 memakai TER bulanan.';
        }

        if ($run->frequency === PayFrequency::Monthly && $run->period_end->month === 12) {
            $this->applyYearEndTax($line, $run, $notes);

            return;
        }

        ['tax' => $tax, 'rate' => $rate] = $this->tax->monthly($line->ptkp_status, $line->taxable_gross);
        $line->pph21 = $tax;
        $line->ter_rate = $rate;
    }

    /**
     * Desember: PPh 21 setahun (Pasal 17) dikurangi yang sudah dipotong Januari–November dari slip yang sudah dikonfirmasi.
     *
     * @param  list<string>  $notes
     */
    private function applyYearEndTax(PayrollLine $line, PayrollRun $run, array &$notes): void
    {
        $previous = PayrollLine::query()
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
            ->where('payroll_lines.employee_id', $line->employee_id)
            ->where('payroll_runs.frequency', PayFrequency::Monthly)
            ->whereIn('payroll_runs.status', [PayrollStatus::Final, PayrollStatus::Paid])
            ->whereYear('payroll_runs.period_end', $run->period_end->year)
            ->where('payroll_runs.period_end', '<', $run->period_start->toDateString())
            ->selectRaw('COALESCE(SUM(payroll_lines.taxable_gross), 0) as gross')
            ->selectRaw('COALESCE(SUM(payroll_lines.pph21), 0) as withheld')
            ->selectRaw('COALESCE(SUM(payroll_lines.bpjs_jht_employee + payroll_lines.bpjs_jp_employee), 0) as pension')
            ->first();

        $joinDate = $line->employee?->join_date;
        $firstMonth = $joinDate !== null && $joinDate->year === $run->period_end->year ? $joinDate->month : 1;

        $annualTax = $this->tax->annual(
            $line->ptkp_status,
            (int) $previous->gross + $line->taxable_gross,
            (int) $previous->pension + $line->bpjs_jht_employee + $line->bpjs_jp_employee,
            12 - $firstMonth + 1,
        );
        $due = $annualTax - (int) $previous->withheld;

        $line->pph21 = max(0, $due);
        $notes[] = 'PPh 21 Desember dihitung setahun: terutang Rp'.number_format($annualTax, 0, ',', '.').', sudah dipotong Rp'.number_format((int) $previous->withheld, 0, ',', '.').'.';

        if ($due < 0) {
            $notes[] = 'Ada kelebihan potong Rp'.number_format(-$due, 0, ',', '.').' yang perlu dikembalikan.';
        }
    }
}
