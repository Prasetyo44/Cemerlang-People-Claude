<?php

namespace App\Models;

use App\Models\Concerns\RecordsChanges;
use Carbon\CarbonImmutable;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'start_time', 'end_time', 'break_minutes', 'late_tolerance_minutes', 'work_days', 'is_active', 'is_security'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory, RecordsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'work_days' => 'array',
            'is_active' => 'boolean',
            'is_security' => 'boolean',
        ];
    }

    public function isWorkDay(CarbonImmutable $date): bool
    {
        return in_array($date->dayOfWeekIso, array_map('intval', $this->work_days ?? []), true);
    }

    /**
     * Jam mulai shift pada tanggal kerja tertentu (WIB).
     */
    public function startsAt(CarbonImmutable $workDate): CarbonImmutable
    {
        return $workDate->setTimeFromTimeString($this->start_time);
    }

    /**
     * Jam selesai shift. Shift malam yang melewati tengah malam selesai keesokan harinya.
     */
    public function endsAt(CarbonImmutable $workDate): CarbonImmutable
    {
        $end = $workDate->setTimeFromTimeString($this->end_time);

        return $end->lessThanOrEqualTo($this->startsAt($workDate)) ? $end->addDay() : $end;
    }
}
