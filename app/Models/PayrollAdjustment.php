<?php

namespace App\Models;

use App\Enums\PayrollAdjustmentKind;
use App\Models\Concerns\RecordsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Koreksi slip gaji yang sudah dikonfirmasi: kekurangan dibayar (gaji susulan) atau kelebihan dipotong di slip periode berikutnya.
 */
#[Fillable(['employee_id', 'source_payroll_line_id', 'kind', 'amount', 'reason', 'payroll_line_id', 'created_by_user_id', 'cancelled_at'])]
class PayrollAdjustment extends Model
{
    use RecordsChanges;

    protected function casts(): array
    {
        return [
            'kind' => PayrollAdjustmentKind::class,
            'amount' => 'integer',
            'cancelled_at' => 'immutable_datetime',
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
     * @return BelongsTo<PayrollLine, $this>
     */
    public function sourceLine(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'source_payroll_line_id');
    }

    /**
     * @return BelongsTo<PayrollLine, $this>
     */
    public function payrollLine(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isSettled(): bool
    {
        return $this->payrollLine !== null && ! $this->payrollLine->payrollRun->isDraft();
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'Dibatalkan',
            $this->payrollLine === null => 'Menunggu slip berikutnya',
            $this->isSettled() => 'Selesai di '.$this->payrollLine->payrollRun->code,
            default => 'Masuk draft '.$this->payrollLine->payrollRun->code,
        };
    }

    public function statusColor(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'gray',
            $this->payrollLine === null => 'warning',
            $this->isSettled() => 'success',
            default => 'info',
        };
    }
}
