<?php

namespace App\Services;

use App\Enums\OvertimePayMethod;
use App\Enums\RequestStatus;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Biaya lembur per peserta SPL yang disetujui: upah lembur (sesuai jenis lembur dan tarif karyawan), uang makan, dan totalnya.
 * Rumusnya sama dengan slip gaji, dipakai halaman Rekap Lembur, file Excel, dan halaman cetak/PDF.
 */
class OvertimeCostReport
{
    private ?OvertimeType $defaultType = null;

    private bool $defaultLoaded = false;

    /**
     * Query peserta lembur yang disetujui, lengkap dengan data yang dibutuhkan untuk menghitung biaya.
     *
     * @return Builder<OvertimeParticipant>
     */
    public static function query(): Builder
    {
        return OvertimeParticipant::query()
            ->join('overtime_requests', 'overtime_requests.id', '=', 'overtime_participants.overtime_request_id')
            ->where('overtime_requests.status', RequestStatus::Approved)
            ->whereNull('overtime_requests.deleted_at')
            ->counted()
            ->select('overtime_participants.*', 'overtime_requests.work_date', 'overtime_requests.timing', 'overtime_requests.code')
            ->with(['employee.department', 'employee.payrollProfile', 'overtimeRequest.overtimeType']);
    }

    /**
     * @return Collection<int, OvertimeParticipant>
     */
    public function participants(CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId = null): Collection
    {
        return self::query()
            ->whereDate('overtime_requests.work_date', '>=', $start)
            ->whereDate('overtime_requests.work_date', '<=', $end)
            ->when($departmentId !== null, fn (Builder $query) => $query->whereHas('employee', fn (Builder $query) => $query->where('department_id', $departmentId)))
            ->orderBy('overtime_requests.work_date')
            ->orderBy('overtime_participants.id')
            ->get();
    }

    /**
     * @return array{type: string, tariff: string, hourly_rate: int, pay: int, meal: int, total: int, missing_rate: bool}
     */
    public function costFor(OvertimeParticipant $participant): array
    {
        $type = $participant->overtimeRequest->overtimeType ?? $this->defaultType();
        $hourlyRate = (int) ($participant->employee->payrollProfile?->overtime_hourly_rate ?? 0);
        $usesEmployeeRate = $type === null || $type->pay_method === OvertimePayMethod::EmployeeRate;

        $pay = $type?->payFor($participant, $hourlyRate) ?? (int) round($participant->paid_hours * (float) $participant->multiplier * $hourlyRate);
        $meal = (int) $participant->meal_allowance;

        return [
            'type' => $type->name ?? 'Lembur Biasa',
            'tariff' => $usesEmployeeRate
                ? ($hourlyRate > 0 ? 'Rp'.number_format($hourlyRate, 0, ',', '.').'/jam' : 'Tarif belum diisi')
                : 'Rp'.number_format($type->rate, 0, ',', '.').match ($type->pay_method) {
                    OvertimePayMethod::FixedHourly => '/jam'.($type->uses_multiplier ? ' × pengali' : ''),
                    OvertimePayMethod::PerPerson => '/orang',
                    default => '/'.($type->unit_label ?: 'satuan'),
                },
            'hourly_rate' => $hourlyRate,
            'pay' => $pay,
            'meal' => $meal,
            'total' => $pay + $meal,
            'missing_rate' => $usesEmployeeRate && $hourlyRate === 0 && $participant->paid_hours > 0,
        ];
    }

    /**
     * @param  Collection<int, OvertimeParticipant>  $participants
     * @return array{count: int, minutes: int, hours: float, pay: int, meal: int, total: int, missing_rate: int}
     */
    public function totals(Collection $participants): array
    {
        $totals = ['count' => $participants->count(), 'minutes' => 0, 'hours' => 0.0, 'pay' => 0, 'meal' => 0, 'total' => 0, 'missing_rate' => 0];

        foreach ($participants as $participant) {
            $cost = $this->costFor($participant);
            $totals['minutes'] += (int) $participant->actual_minutes;
            $totals['hours'] += (float) $participant->paid_hours;
            $totals['pay'] += $cost['pay'];
            $totals['meal'] += $cost['meal'];
            $totals['total'] += $cost['total'];
            $totals['missing_rate'] += $cost['missing_rate'] ? 1 : 0;
        }

        return $totals;
    }

    /**
     * Ringkasan per karyawan untuk Excel dan halaman cetak.
     *
     * @param  Collection<int, OvertimeParticipant>  $participants
     * @return list<array{nik: string, name: string, department: ?string, count: int, minutes: int, hours: float, pay: int, meal: int, total: int}>
     */
    public function perEmployee(Collection $participants): array
    {
        return $participants->groupBy('employee_id')->map(function (Collection $rows): array {
            $employee = $rows->first()->employee;
            $totals = $this->totals($rows);

            return [
                'nik' => (string) $employee->nik, 'name' => $employee->name, 'department' => $employee->department?->name,
                'count' => $totals['count'], 'minutes' => $totals['minutes'], 'hours' => $totals['hours'],
                'pay' => $totals['pay'], 'meal' => $totals['meal'], 'total' => $totals['total'],
            ];
        })->sortBy('name')->values()->all();
    }

    private function defaultType(): ?OvertimeType
    {
        if (! $this->defaultLoaded) {
            $this->defaultType = OvertimeType::default();
            $this->defaultLoaded = true;
        }

        return $this->defaultType;
    }
}
