<?php

namespace App\Models;

use App\Enums\PtkpStatus;
use App\Enums\TaxMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Slip gaji satu karyawan dalam satu periode.
 */
#[Fillable([
    'payroll_run_id', 'employee_id', 'employee_nik', 'employee_name', 'department_name', 'position_name', 'bank_account_number',
    'bank_account_name', 'ptkp_status', 'tax_method', 'days_worked', 'base_pay', 'fixed_allowance', 'overtime_hours', 'overtime_pay',
    'meal_allowance', 'holiday_bonus', 'holiday_bonus_override', 'adjustment_addition', 'extra_allowance', 'extra_allowance_note', 'deduction', 'deduction_note', 'cooperative_deduction',
    'adjustment_deduction', 'loan_deduction', 'pph21_override',
    'bpjs_health_employee', 'bpjs_jht_employee', 'bpjs_jp_employee', 'bpjs_health_company', 'bpjs_jht_company', 'bpjs_jp_company',
    'bpjs_jkk_company', 'bpjs_jkm_company', 'taxable_gross', 'ter_rate', 'pph21', 'gross_pay', 'net_pay', 'calculation_note',
])]
class PayrollLine extends Model
{
    use LogsActivity;

    /**
     * Kolom uang yang disimpan sebagai rupiah bulat.
     *
     * @var list<string>
     */
    public const MONEY_COLUMNS = [
        'base_pay', 'fixed_allowance', 'overtime_pay', 'meal_allowance', 'holiday_bonus', 'adjustment_addition', 'extra_allowance', 'deduction', 'cooperative_deduction', 'adjustment_deduction', 'loan_deduction',
        'bpjs_health_employee', 'bpjs_jht_employee', 'bpjs_jp_employee', 'bpjs_health_company', 'bpjs_jht_company', 'bpjs_jp_company',
        'bpjs_jkk_company', 'bpjs_jkm_company', 'taxable_gross', 'pph21', 'gross_pay', 'net_pay',
    ];

    protected function casts(): array
    {
        return [
            ...array_fill_keys(self::MONEY_COLUMNS, 'integer'),
            'days_worked' => 'integer',
            'overtime_hours' => 'float',
            'pph21_override' => 'integer',
            'holiday_bonus_override' => 'integer',
            'ter_rate' => 'float',
            'ptkp_status' => PtkpStatus::class,
            'tax_method' => TaxMethod::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['base_pay', 'extra_allowance', 'holiday_bonus', 'holiday_bonus_override', 'deduction', 'cooperative_deduction', 'pph21_override', 'net_pay'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Gaji susulan atau kelebihan bayar dari periode lalu yang dimuat di slip ini.
     *
     * @return HasMany<PayrollAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /**
     * Cicilan kasbon yang dipotong di slip ini.
     *
     * @return HasMany<EmployeeLoanInstallment, $this>
     */
    public function loanPayments(): HasMany
    {
        return $this->hasMany(EmployeeLoanInstallment::class);
    }

    public function employeeBpjsTotal(): int
    {
        return $this->bpjs_health_employee + $this->bpjs_jht_employee + $this->bpjs_jp_employee;
    }

    public function totalDeductions(): int
    {
        return $this->employeeBpjsTotal() + $this->pph21 + $this->deduction + $this->cooperative_deduction + $this->adjustment_deduction + $this->loan_deduction;
    }
}
