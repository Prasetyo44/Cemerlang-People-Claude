<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\SecurityGuardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Petugas security dari vendor (pihak ketiga). Bukan karyawan: tidak ikut cuti, payroll, maupun penilaian kinerja.
 */
#[Fillable(['guard_code', 'name', 'vendor_name', 'phone', 'branch_id', 'shift_id', 'machine_pin', 'user_id', 'is_active', 'is_squad_leader', 'notes'])]
class SecurityGuard extends Model
{
    /** @use HasFactory<SecurityGuardFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'is_squad_leader' => false,
    ];

    protected static function booted(): void
    {
        static::saved(function (SecurityGuard $guard): void {
            if ($guard->wasChanged('is_active') && $guard->user !== null) {
                $guard->user->update(['is_active' => $guard->is_active]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_squad_leader' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<SecurityAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(SecurityAttendance::class);
    }

    /**
     * @return HasMany<SecuritySchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(SecuritySchedule::class);
    }

    /**
     * Shift petugas pada tanggal tertentu: dari jadwal jaga bila sudah diatur, selain itu shift bawaannya.
     */
    public function shiftOn(CarbonInterface $date): ?Shift
    {
        $scheduled = $this->schedules()->with('shift')->whereDate('work_date', $date->toDateString())->first();

        return $scheduled?->shift ?? $this->shift;
    }
}
