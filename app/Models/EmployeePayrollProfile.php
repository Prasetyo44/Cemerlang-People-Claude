<?php

namespace App\Models;

use App\Enums\PtkpStatus;
use App\Enums\TaxMethod;
use Database\Factories\EmployeePayrollProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Data gaji tetap seorang karyawan. Hanya Direksi yang boleh melihat dan mengubahnya; setiap perubahan tercatat.
 */
#[Fillable([
    'employee_id', 'is_included', 'base_salary', 'daily_wage', 'fixed_allowance', 'overtime_hourly_rate', 'ptkp_status',
    'tax_method', 'npwp', 'bpjs_health', 'bpjs_employment', 'bpjs_pension', 'bank_account_number', 'bank_account_name', 'notes',
])]
class EmployeePayrollProfile extends Model
{
    /** @use HasFactory<EmployeePayrollProfileFactory> */
    use HasFactory, LogsActivity;

    protected $attributes = [
        'is_included' => true,
        'ptkp_status' => 'TK/0',
        'tax_method' => 'ter',
    ];

    protected function casts(): array
    {
        return [
            'is_included' => 'boolean',
            'base_salary' => 'integer',
            'daily_wage' => 'integer',
            'fixed_allowance' => 'integer',
            'overtime_hourly_rate' => 'integer',
            'ptkp_status' => PtkpStatus::class,
            'tax_method' => TaxMethod::class,
            'bpjs_health' => 'boolean',
            'bpjs_employment' => 'boolean',
            'bpjs_pension' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
