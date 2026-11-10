<?php

namespace App\Models;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use Database\Factories\PayrollRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Satu periode penggajian (bulanan, atau mingguan Kamis–Rabu untuk Harian Lepas). Draft → dikonfirmasi Direksi (HL: dilaporkan HRD) → dibayar Finance.
 */
#[Fillable([
    'code', 'frequency', 'period_start', 'period_end', 'pay_date', 'status', 'notes', 'holiday_name', 'holiday_date', 'created_by_user_id',
    'confirmed_by_user_id', 'confirmed_at', 'paid_by_user_id', 'paid_at', 'payment_reference',
])]
class PayrollRun extends Model
{
    /** @use HasFactory<PayrollRunFactory> */
    use HasFactory, LogsActivity;

    protected function casts(): array
    {
        return [
            'frequency' => PayFrequency::class,
            'status' => PayrollStatus::class,
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'pay_date' => 'immutable_date',
            'holiday_date' => 'immutable_date',
            'confirmed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'pay_date', 'payment_reference', 'holiday_name', 'holiday_date'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return HasMany<PayrollLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class)->orderBy('employee_name');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollStatus::Draft;
    }

    public function periodLabel(): string
    {
        return $this->frequency === PayFrequency::Monthly && $this->period_start->day === 1 && $this->period_end->isSameDay($this->period_start->endOfMonth())
            ? $this->period_start->translatedFormat('F Y')
            : $this->period_start->translatedFormat('d M Y').' – '.$this->period_end->translatedFormat('d M Y');
    }
}
