<?php

namespace App\Models;

use App\Services\ShiftRoster;
use Database\Factories\ShiftScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal shift satu karyawan pada satu tanggal (shift bergilir produksi). is_day_off = libur terjadwal.
 * Tanggal tanpa jadwal mengikuti shift tetap karyawan di Data Karyawan.
 */
#[Fillable(['employee_id', 'work_date', 'shift_id', 'is_day_off', 'set_by_user_id'])]
class ShiftSchedule extends Model
{
    /** @use HasFactory<ShiftScheduleFactory> */
    use HasFactory;

    /**
     * Jadwal yang tersimpan sementara di ShiftRoster dibuang setiap ada perubahan.
     */
    protected static function booted(): void
    {
        static::saved(fn () => app(ShiftRoster::class)->forget());
        static::deleted(fn () => app(ShiftRoster::class)->forget());
    }

    protected function casts(): array
    {
        return [
            'work_date' => 'immutable_date',
            'is_day_off' => 'boolean',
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by_user_id');
    }
}
