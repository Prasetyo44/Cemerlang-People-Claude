<?php

namespace App\Services;

use App\Enums\AttendanceSource;
use App\Models\AttendanceLog;
use App\Models\AttendanceMachine;
use App\Models\Employee;
use App\Models\SecurityGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menerima log scan dari program penghubung mesin Magic Fiface di LAN kantor.
 */
class MachineLogIngestor
{
    public function __construct(private AttendanceProcessor $processor, private SecurityAttendanceService $securityAttendance) {}

    /**
     * @param  list<array{userId: string, timestamp: string, punch?: int|null}>  $events
     * @return array{accepted: int, duplicates: int, unmapped: int}
     */
    public function ingest(AttendanceMachine $machine, array $events): array
    {
        $machine->forceFill(['last_seen_at' => now()])->save();

        if ($events === []) {
            return ['accepted' => 0, 'duplicates' => 0, 'unmapped' => 0];
        }

        $pins = array_values(array_unique(array_map(fn (array $event): string => (string) $event['userId'], $events)));
        $employees = Employee::query()->whereIn('machine_pin', $pins)->with('shift')->get()->keyBy('machine_pin');
        $guards = SecurityGuard::query()->whereIn('machine_pin', $pins)->where('is_active', true)->with('shift')->get()->keyBy('machine_pin');

        $inserted = 0;
        $unmapped = 0;
        $touched = [];
        $guardScans = [];

        DB::transaction(function () use ($machine, $events, $employees, $guards, &$inserted, &$unmapped, &$touched, &$guardScans): void {
            foreach ($events as $event) {
                $pin = (string) $event['userId'];
                $scannedAt = CarbonImmutable::parse($event['timestamp'])->setTimezone(config('app.timezone'));
                $employee = $employees->get($pin);

                $created = AttendanceLog::query()->insertOrIgnore([
                    'employee_id' => $employee?->id,
                    'attendance_machine_id' => $machine->id,
                    'source' => AttendanceSource::Machine->value,
                    'machine_pin' => $pin,
                    'scanned_at' => $scannedAt->toDateTimeString(),
                    'punch_code' => isset($event['punch']) ? (string) $event['punch'] : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $inserted += $created;

                if ($employee === null && $guards->has($pin)) {
                    if ($created > 0) {
                        $guardScans[] = [$guards->get($pin), $scannedAt];
                    }

                    continue;
                }

                if ($employee === null) {
                    $unmapped += $created;

                    continue;
                }

                if ($created > 0) {
                    $workDate = $this->processor->workDateFor($employee, $scannedAt)->toDateString();
                    $touched[$employee->id.'|'.$workDate] = [$employee, $workDate];
                }
            }
        });

        usort($guardScans, fn (array $first, array $second): int => $first[1] <=> $second[1]);

        foreach ($guardScans as [$guard, $scannedAt]) {
            $this->securityAttendance->recordScan($guard, $scannedAt);
        }

        foreach ($touched as [$employee, $workDate]) {
            $this->processor->process($employee, CarbonImmutable::parse($workDate));
        }

        return ['accepted' => count($events), 'duplicates' => count($events) - $inserted, 'unmapped' => $unmapped];
    }

    /**
     * Setelah HRD mengisi ID mesin karyawan, hubungkan log lama yang belum terpetakan lalu proses ulang tanggalnya.
     */
    public function linkUnmappedLogs(Employee $employee): int
    {
        if ($employee->machine_pin === null) {
            return 0;
        }

        $logs = AttendanceLog::query()->whereNull('employee_id')->where('machine_pin', $employee->machine_pin)->get();

        if ($logs->isEmpty()) {
            return 0;
        }

        AttendanceLog::query()->whereKey($logs->modelKeys())->update(['employee_id' => $employee->id]);

        $logs->map(fn (AttendanceLog $log): string => $this->processor->workDateFor($employee, $log->scanned_at)->toDateString())
            ->unique()
            ->each(fn (string $date) => $this->processor->process($employee, CarbonImmutable::parse($date)));

        return $logs->count();
    }
}
