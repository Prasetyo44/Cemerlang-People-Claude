<?php

namespace App\Models;

use App\Enums\OvertimeAdditionStatus;
use App\Enums\OvertimePayMethod;
use App\Enums\OvertimeResult;
use App\Enums\RequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu karyawan dalam SPL beserta hasil hitung lembur dari absensi aktualnya.
 */
#[Fillable([
    'overtime_request_id', 'employee_id', 'regular_start_at', 'regular_end_at', 'actual_minutes', 'paid_hours', 'multiplier',
    'meal_allowance', 'quantity', 'calculation_note', 'result', 'result_note', 'follow_up', 'result_by_user_id', 'result_at',
    'addition_status', 'addition_reason', 'added_by_user_id', 'added_at', 'addition_decided_by_user_id', 'addition_decided_at', 'addition_note',
])]
class OvertimeParticipant extends Model
{
    protected function casts(): array
    {
        return [
            'regular_start_at' => 'immutable_datetime',
            'regular_end_at' => 'immutable_datetime',
            'actual_minutes' => 'integer',
            'paid_hours' => 'integer',
            'multiplier' => 'float',
            'meal_allowance' => 'integer',
            'quantity' => 'float',
            'result' => OvertimeResult::class,
            'result_at' => 'immutable_datetime',
            'addition_status' => OvertimeAdditionStatus::class,
            'added_at' => 'immutable_datetime',
            'addition_decided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<OvertimeRequest, $this>
     */
    public function overtimeRequest(): BelongsTo
    {
        return $this->belongsTo(OvertimeRequest::class);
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
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function additionDecidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'addition_decided_by_user_id');
    }

    /**
     * Peserta yang ikut dihitung: peserta awal SPL dan peserta tambahan yang sudah disetujui.
     *
     * @param  Builder<OvertimeParticipant>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->whereNull('overtime_participants.addition_status')
            ->orWhere('overtime_participants.addition_status', OvertimeAdditionStatus::Approved->value));
    }

    public function isCounted(): bool
    {
        return $this->addition_status === null || $this->addition_status === OvertimeAdditionStatus::Approved;
    }

    public function isPendingAddition(): bool
    {
        return $this->addition_status === OvertimeAdditionStatus::Pending;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resultBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_by_user_id');
    }

    /**
     * Jam lembur tertimbang, bayaran lembur sesuai jenis lembur masing-masing SPL, dan uang makan dari SPL yang disetujui.
     *
     * @return array{weighted_hours: float, pay: int, meal_allowance: int, employee_rate_hours: int}
     */
    public static function totalsFor(int $employeeId, CarbonImmutable $start, CarbonImmutable $end, int $employeeHourlyRate = 0): array
    {
        $participants = self::query()
            ->counted()
            ->where('employee_id', $employeeId)
            ->whereHas('overtimeRequest', fn ($query) => $query
                ->where('status', RequestStatus::Approved)
                ->whereDate('work_date', '>=', $start)
                ->whereDate('work_date', '<=', $end))
            ->with('overtimeRequest.overtimeType')
            ->get();
        $default = OvertimeType::default();
        $totals = ['weighted_hours' => 0.0, 'pay' => 0, 'meal_allowance' => 0, 'employee_rate_hours' => 0];

        foreach ($participants as $participant) {
            $type = $participant->overtimeRequest->overtimeType ?? $default;
            $totals['meal_allowance'] += $participant->meal_allowance;
            $totals['employee_rate_hours'] += $type === null || $type->pay_method === OvertimePayMethod::EmployeeRate ? $participant->paid_hours : 0;

            if ($type === null || $type->pay_method->isHourly()) {
                $totals['weighted_hours'] += $participant->paid_hours * ($type === null || $type->uses_multiplier ? $participant->multiplier : 1.0);
            }

            $totals['pay'] += $type?->payFor($participant, $employeeHourlyRate) ?? (int) round($participant->paid_hours * $participant->multiplier * $employeeHourlyRate);
        }

        $totals['weighted_hours'] = round($totals['weighted_hours'], 2);

        return $totals;
    }
}
