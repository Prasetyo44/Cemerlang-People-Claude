<?php

namespace App\Models;

use App\Enums\EmployeeLoanStatus;
use App\Enums\PayrollStatus;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\EmployeeLoanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kasbon karyawan: disetujui Direksi, lalu dicicil otomatis di setiap slip gaji sampai lunas.
 */
#[Fillable([
    'code', 'employee_id', 'amount', 'installments', 'installment_amount', 'reason', 'status',
    'requested_by_user_id', 'decided_by_user_id', 'decided_at', 'decision_note', 'settled_at',
])]
class EmployeeLoan extends Model
{
    /** @use HasFactory<EmployeeLoanFactory> */
    use HasFactory, RecordsChanges;

    protected function casts(): array
    {
        return [
            'status' => EmployeeLoanStatus::class,
            'amount' => 'integer',
            'installments' => 'integer',
            'installment_amount' => 'integer',
            'decided_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /**
     * @return HasMany<EmployeeLoanInstallment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(EmployeeLoanInstallment::class);
    }

    /**
     * Cicilan yang sudah benar-benar dipotong, yaitu di slip gaji yang sudah dikonfirmasi Direksi.
     */
    public function paidAmount(): int
    {
        return (int) $this->payments()
            ->whereHas('payrollLine.payrollRun', fn ($query) => $query->where('status', '!=', PayrollStatus::Draft))
            ->sum('amount');
    }

    public function remainingAmount(): int
    {
        return max(0, $this->amount - $this->paidAmount());
    }
}
