<?php

namespace App\Services;

use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal shift bergilir: shift karyawan pada tanggal tertentu. Urutan: jadwal di menu Jadwal Shift (shift atau libur),
 * bila tidak ada jadwal ikut shift tetap di Data Karyawan. Sabtu/Minggu tetap mengikuti aturan "selalu lembur" di Pengaturan Umum.
 */
class ShiftRoster
{
    /**
     * Jadwal yang sudah dibaca, "employeeId|tanggal" => ShiftSchedule|false (false = tidak ada jadwal).
     *
     * @var array<string, ShiftSchedule|false>
     */
    private array $cache = [];

    /**
     * Shift karyawan pada tanggal ini. Null bila libur terjadwal atau karyawan tidak punya shift.
     */
    public function shiftOn(Employee $employee, CarbonImmutable $date): ?Shift
    {
        $schedule = $this->scheduleOn($employee, $date);

        if ($schedule === null) {
            return $employee->shift;
        }

        return $schedule->is_day_off ? null : $schedule->shift;
    }

    /**
     * Apakah tanggal ini hari kerja menurut shift (tanpa memeriksa libur nasional).
     */
    public function worksOn(Employee $employee, CarbonImmutable $date): bool
    {
        $schedule = $this->scheduleOn($employee, $date);

        if ($schedule !== null) {
            return ! $schedule->is_day_off && $schedule->shift !== null;
        }

        return $employee->shift === null ? $date->isWeekday() : $employee->shift->isWorkDay($date);
    }

    public function scheduleOn(Employee $employee, CarbonImmutable $date): ?ShiftSchedule
    {
        if (! FeatureSwitch::isEnabled('shift_schedules')) {
            return null;
        }

        $key = $employee->id.'|'.$date->toDateString();

        if (! array_key_exists($key, $this->cache)) {
            $this->cache[$key] = ShiftSchedule::query()->with('shift')
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $date->toDateString())
                ->first() ?? false;
        }

        return $this->cache[$key] ?: null;
    }

    /**
     * Membaca jadwal banyak karyawan sekaligus supaya halaman dan rekap tidak lambat.
     *
     * @param  list<int>  $employeeIds
     */
    public function preload(array $employeeIds, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if (! FeatureSwitch::isEnabled('shift_schedules')) {
            return;
        }

        $found = ShiftSchedule::query()->with('shift')
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->get()
            ->keyBy(fn (ShiftSchedule $schedule): string => $schedule->employee_id.'|'.$schedule->work_date->toDateString());

        foreach ($employeeIds as $employeeId) {
            for ($day = $start->startOfDay(); $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                $key = $employeeId.'|'.$day->toDateString();
                $this->cache[$key] = $found->get($key) ?? false;
            }
        }
    }

    public function forget(): void
    {
        $this->cache = [];
    }

    /**
     * HRD/IT mengatur semua karyawan; Kepala ke atas mengatur bawahannya; jabatan "Boleh membuat SPL" (misalnya Admin Produksi)
     * mengatur karyawan di departemennya yang di bawah jenjang Manager.
     */
    public static function canManage(?User $user): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }

        if ($user->isHrd()) {
            return true;
        }

        $employee = $user->employee;

        return $employee !== null && ($employee->positionLevel()->value >= PositionLevel::Kepala->value || $employee->position?->can_submit_overtime === true);
    }

    /**
     * Karyawan aktif yang jadwalnya boleh diatur pengguna ini.
     *
     * @return Collection<int, Employee>
     */
    public function manageableEmployees(User $user, ?int $departmentId = null): Collection
    {
        $query = Employee::query()->where('is_active', true)->with(['shift', 'department.parent', 'position'])->orderBy('name')
            ->when($departmentId !== null, fn ($query) => $query->where('department_id', $departmentId));

        if ($user->isHrd()) {
            return $query->get();
        }

        if (! self::canManage($user)) {
            return collect();
        }

        $actor = $user->employee;
        $subordinates = array_values(array_diff($user->visibleEmployeeIds(), [$actor->id]));

        return $query->get()->filter(function (Employee $employee) use ($actor, $subordinates): bool {
            if (in_array($employee->id, $subordinates, true)) {
                return true;
            }

            return $actor->position?->can_submit_overtime === true
                && $employee->positionLevel()->value < PositionLevel::Manager->value
                && $employee->id !== $actor->id
                && in_array($actor->department_id, $employee->department?->lineageIds() ?? [], true);
        })->values();
    }

    /**
     * Mengisi satu sel jadwal. $choice: id shift, "libur", atau "" (hapus jadwal, kembali ke shift tetap).
     */
    public function set(Employee $employee, CarbonImmutable $date, string $choice, User $actor): ?ShiftSchedule
    {
        $this->ensureCanEdit($employee, $date, $actor);

        if ($choice === '') {
            ShiftSchedule::query()->where('employee_id', $employee->id)->whereDate('work_date', $date->toDateString())->delete();
            unset($this->cache[$employee->id.'|'.$date->toDateString()]);

            return null;
        }

        $shift = $choice === 'libur' ? null : Shift::query()->where('is_active', true)->where('is_security', false)->find((int) $choice);

        if ($choice !== 'libur' && $shift === null) {
            throw new BusinessRuleException('Pilih shift yang aktif.');
        }

        $schedule = ShiftSchedule::query()->where('employee_id', $employee->id)->whereDate('work_date', $date->toDateString())->first()
            ?? new ShiftSchedule(['employee_id' => $employee->id, 'work_date' => $date->toDateString()]);
        $schedule->fill(['shift_id' => $shift?->id, 'is_day_off' => $shift === null, 'set_by_user_id' => $actor->id])->save();
        $this->cache[$employee->id.'|'.$date->toDateString()] = $schedule->setRelation('shift', $shift);

        $this->reprocessAttendance($employee, $date);

        return $schedule;
    }

    /**
     * Membuat jadwal bergilir: tiap minggu karyawan pindah ke shift berikutnya dalam urutan (misalnya Pagi → Siang → Malam).
     * Hari dalam seminggu ikut hari kerja shift masing-masing; hari lainnya libur. Jadwal yang sudah ada ditimpa.
     *
     * @param  list<int>  $employeeIds
     * @param  list<int>  $shiftOrder
     */
    public function rotate(array $employeeIds, CarbonImmutable $weekStart, int $weeks, array $shiftOrder, User $actor, int $startIndex = 0): int
    {
        if ($weeks < 1 || $weeks > 26) {
            throw new BusinessRuleException('Jumlah minggu 1 sampai 26.');
        }

        $shifts = Shift::query()->where('is_active', true)->where('is_security', false)->whereKey($shiftOrder)->get()->keyBy('id');
        $shiftOrder = array_values(array_filter(array_map('intval', $shiftOrder), fn (int $id): bool => $shifts->has($id)));

        if ($shiftOrder === []) {
            throw new BusinessRuleException('Pilih minimal satu shift untuk urutan bergilir.');
        }

        $employees = $this->manageableEmployees($actor)->whereIn('id', array_map('intval', $employeeIds))->values();

        if ($employees->count() !== count(array_unique($employeeIds))) {
            throw new BusinessRuleException('Ada karyawan yang jadwalnya tidak bisa Anda atur.');
        }

        $weekStart = $weekStart->startOfWeek();
        $this->ensureNotLocked($weekStart);
        $count = 0;

        DB::transaction(function () use ($employees, $weekStart, $weeks, $shiftOrder, $shifts, $actor, $startIndex, &$count): void {
            for ($week = 0; $week < $weeks; $week++) {
                $shift = $shifts->get($shiftOrder[($week + $startIndex) % count($shiftOrder)]);

                foreach ($employees as $employee) {
                    for ($offset = 0; $offset < 7; $offset++) {
                        $date = $weekStart->addWeeks($week)->addDays($offset);
                        ShiftSchedule::query()->updateOrCreate(
                            ['employee_id' => $employee->id, 'work_date' => $date->toDateString()],
                            ['shift_id' => $shift->isWorkDay($date) ? $shift->id : null, 'is_day_off' => ! $shift->isWorkDay($date), 'set_by_user_id' => $actor->id],
                        );
                        $count++;
                    }
                }
            }
        });

        $this->forget();

        return $count;
    }

    /**
     * Menyalin jadwal minggu sebelumnya ke minggu ini untuk karyawan yang boleh diatur. Sel yang sudah terisi tidak ditimpa.
     *
     * @param  list<int>  $employeeIds
     */
    public function copyPreviousWeek(array $employeeIds, CarbonImmutable $weekStart, User $actor): int
    {
        $weekStart = $weekStart->startOfWeek();
        $this->ensureNotLocked($weekStart);
        $allowed = $this->manageableEmployees($actor)->pluck('id')->intersect($employeeIds)->values()->all();
        $copied = 0;

        $previous = ShiftSchedule::query()->whereIn('employee_id', $allowed)
            ->whereDate('work_date', '>=', $weekStart->subWeek()->toDateString())
            ->whereDate('work_date', '<', $weekStart->toDateString())
            ->get();

        foreach ($previous as $schedule) {
            $date = $schedule->work_date->addWeek();
            $exists = ShiftSchedule::query()->where('employee_id', $schedule->employee_id)->whereDate('work_date', $date->toDateString())->exists();

            if (! $exists) {
                ShiftSchedule::query()->create([
                    'employee_id' => $schedule->employee_id,
                    'work_date' => $date->toDateString(),
                    'shift_id' => $schedule->shift_id,
                    'is_day_off' => $schedule->is_day_off,
                    'set_by_user_id' => $actor->id,
                ]);
                $copied++;
            }
        }

        $this->forget();

        return $copied;
    }

    private function ensureCanEdit(Employee $employee, CarbonImmutable $date, User $actor): void
    {
        if (! $this->manageableEmployees($actor)->contains('id', $employee->id)) {
            throw new BusinessRuleException('Anda tidak bisa mengatur jadwal karyawan ini.');
        }

        $this->ensureNotLocked($date);
    }

    private function ensureNotLocked(CarbonImmutable $date): void
    {
        if ($date->isBefore(today()->subDays(7)->toImmutable())) {
            throw new BusinessRuleException('Jadwal yang sudah lewat lebih dari seminggu tidak bisa diubah.');
        }

        if (app(PeriodLockService::class)->isClosed($date)) {
            throw new BusinessRuleException('Periode absensi tanggal ini sudah ditutup.');
        }
    }

    /**
     * Absensi hari yang sudah lewat dihitung ulang supaya status telat/alpa mengikuti jadwal baru.
     */
    private function reprocessAttendance(Employee $employee, CarbonImmutable $date): void
    {
        if ($date->isFuture()) {
            return;
        }

        app(AttendanceProcessor::class)->process($employee, $date);
    }
}
