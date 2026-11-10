<?php

namespace App\Models;

use App\Enums\OvertimePayMethod;
use App\Models\Concerns\RecordsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jenis lembur beserta cara hitungnya, misalnya Lembur Biasa, Lembur Cuci Jerigen, Lembur Spray.
 */
#[Fillable(['name', 'pay_method', 'rate', 'unit_label', 'uses_multiplier', 'gets_meal_allowance', 'description', 'is_default', 'is_active'])]
class OvertimeType extends Model
{
    use RecordsChanges;

    protected static function booted(): void
    {
        static::saved(function (OvertimeType $type): void {
            if ($type->is_default) {
                self::query()->whereKeyNot($type->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'pay_method' => OvertimePayMethod::class,
            'rate' => 'integer',
            'uses_multiplier' => 'boolean',
            'gets_meal_allowance' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Jenis bawaan untuk SPL yang tidak memilih jenis (dan SPL lama sebelum menu ini ada).
     */
    public static function default(): ?self
    {
        return self::query()->where('is_default', true)->first();
    }

    /**
     * Bayaran satu peserta SPL dengan jenis lembur ini.
     */
    public function payFor(OvertimeParticipant $participant, int $employeeHourlyRate): int
    {
        $multiplier = $this->uses_multiplier ? (float) $participant->multiplier : 1.0;

        return (int) round(match ($this->pay_method) {
            OvertimePayMethod::EmployeeRate => $participant->paid_hours * $multiplier * $employeeHourlyRate,
            OvertimePayMethod::FixedHourly => $participant->paid_hours * $multiplier * $this->rate,
            OvertimePayMethod::PerPerson => $participant->actual_minutes > 0 ? $this->rate : 0,
            OvertimePayMethod::PerUnit => (float) ($participant->quantity ?? 0) * $this->rate,
        });
    }

    public function summary(): string
    {
        $rupiah = 'Rp'.number_format($this->rate, 0, ',', '.');

        return match ($this->pay_method) {
            OvertimePayMethod::EmployeeRate => 'Per jam × tarif karyawan',
            OvertimePayMethod::FixedHourly => "{$rupiah} per jam",
            OvertimePayMethod::PerPerson => "{$rupiah} per orang",
            OvertimePayMethod::PerUnit => "{$rupiah} per ".($this->unit_label ?: 'satuan'),
        }.($this->uses_multiplier && $this->pay_method->isHourly() ? ', dikali pengali hari' : '').($this->gets_meal_allowance ? ', dapat uang makan' : '');
    }

    /**
     * @return HasMany<OvertimeRequest, $this>
     */
    public function overtimeRequests(): HasMany
    {
        return $this->hasMany(OvertimeRequest::class);
    }
}
