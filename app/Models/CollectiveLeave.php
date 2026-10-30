<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CollectiveLeaveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rencana cuti bersama dari HRD. Saat dibuat, setiap karyawan yang ikut langsung mendapat cuti yang disetujui
 * dan saldo cutinya terpotong; saat dibatalkan, cuti itu dibatalkan dan saldonya kembali.
 */
#[Fillable(['name', 'year', 'dates', 'leave_type_id', 'created_by_user_id', 'cancelled_at', 'cancelled_by_user_id', 'cancel_reason'])]
class CollectiveLeave extends Model
{
    /** @use HasFactory<CollectiveLeaveFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'dates' => 'array',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<EmployeeRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(EmployeeRequest::class);
    }

    /**
     * @return HasMany<Holiday, $this>
     */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Hanya bisa dibatalkan selama belum ada tanggal yang sudah lewat atau sedang berlangsung.
     */
    public function isCancellable(): bool
    {
        return ! $this->isCancelled() && $this->firstDate()->isAfter(today());
    }

    public function firstDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->dates[0]);
    }

    /**
     * Contoh: "24, 26 Des 2026" atau "31 Mar, 1 Apr 2027".
     */
    public function datesLabel(): string
    {
        $dates = collect($this->dates)->map(fn (string $date): CarbonImmutable => CarbonImmutable::parse($date));

        return $dates->groupBy(fn (CarbonImmutable $date): string => $date->translatedFormat('M'))
            ->map(fn ($group, string $month): string => $group->map(fn (CarbonImmutable $date): string => $date->format('j'))->implode(', ').' '.$month)
            ->implode(', ').' '.$this->year;
    }
}
