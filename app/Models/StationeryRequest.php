<?php

namespace App\Models;

use App\Enums\StationeryRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Bon ATK karyawan. Stok langsung dipesan saat bon diajukan, dan dikembalikan bila bon ditolak, dibatalkan,
 * atau diserahkan kurang dari permintaan.
 */
#[Fillable([
    'code', 'employee_id', 'branch_id', 'purpose', 'service_date', 'status', 'note', 'receiver_name', 'prepared_at', 'issued_at',
    'processed_by_user_id', 'created_by_user_id',
])]
class StationeryRequest extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'status' => StationeryRequestStatus::class,
            'service_date' => 'immutable_date',
            'prepared_at' => 'immutable_datetime',
            'issued_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'note', 'receiver_name'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<StationeryRequestLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StationeryRequestLine::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [StationeryRequestStatus::Submitted, StationeryRequestStatus::Prepared], true);
    }
}
