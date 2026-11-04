<?php

namespace Tests\Feature;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\AttendanceMachine;
use App\Models\Employee;
use App\Models\Shift;
use App\Services\AttendanceProcessor;
use App\Services\GpsAttendanceService;
use App\Services\MachineLogIngestor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceProcessorTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceMachine $machine;

    private MachineLogIngestor $ingestor;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        $this->machine = AttendanceMachine::factory()->create();
        $this->ingestor = app(MachineLogIngestor::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_first_scan_is_check_in_and_last_scan_after_mid_shift_is_check_out(): void
    {
        $employee = Employee::factory()->create(['machine_pin' => '17']);

        $result = $this->ingestor->ingest($this->machine, [
            $this->event('17', '2026-11-03 07:50:10'),
            $this->event('17', '2026-11-03 07:51:00'),
            $this->event('17', '2026-11-03 12:05:00'),
            $this->event('17', '2026-11-03 17:02:00'),
        ]);

        $attendance = Attendance::firstWhere('employee_id', $employee->id);

        $this->assertSame(['accepted' => 4, 'duplicates' => 0, 'unmapped' => 0], $result);
        $this->assertSame('07:50', $attendance->check_in_at->format('H:i'));
        $this->assertSame('17:02', $attendance->check_out_at->format('H:i'));
        $this->assertSame(AttendanceStatus::Present, $attendance->status);
        $this->assertSame(AttendanceSource::Machine, $attendance->check_in_source);
    }

    public function test_a_single_morning_scan_is_not_treated_as_check_out(): void
    {
        $employee = Employee::factory()->create(['machine_pin' => '18']);

        $this->ingestor->ingest($this->machine, [$this->event('18', '2026-11-03 07:58:00')]);

        $attendance = Attendance::firstWhere('employee_id', $employee->id);
        $this->assertNotNull($attendance->check_in_at);
        $this->assertNull($attendance->check_out_at);
    }

    public function test_late_minutes_count_from_shift_start_once_tolerance_is_exceeded(): void
    {
        $employee = Employee::factory()->create(['machine_pin' => '19']);

        $this->ingestor->ingest($this->machine, [
            $this->event('19', '2026-11-03 08:04:00'),
            $this->event('19', '2026-11-02 08:20:00'),
        ]);

        $onTime = Attendance::where('employee_id', $employee->id)->whereDate('work_date', '2026-11-03')->first();
        $late = Attendance::where('employee_id', $employee->id)->whereDate('work_date', '2026-11-02')->first();

        $this->assertSame(AttendanceStatus::Present, $onTime->status);
        $this->assertSame(AttendanceStatus::Late, $late->status);
        $this->assertSame(20, $late->late_minutes);
    }

    public function test_night_shift_check_out_after_midnight_belongs_to_the_previous_work_date(): void
    {
        $night = Shift::factory()->create(['name' => 'Shift Malam', 'start_time' => '20:00', 'end_time' => '05:00']);
        $employee = Employee::factory()->create(['machine_pin' => '20', 'shift_id' => $night->id]);

        $this->ingestor->ingest($this->machine, [
            $this->event('20', '2026-11-02 19:55:00'),
            $this->event('20', '2026-11-03 05:10:00'),
        ]);

        $attendances = Attendance::where('employee_id', $employee->id)->get();

        $this->assertCount(1, $attendances);
        $this->assertSame('2026-11-02', $attendances->first()->work_date->toDateString());
        $this->assertSame('2026-11-03 05:10', $attendances->first()->check_out_at->format('Y-m-d H:i'));
    }

    public function test_duplicate_scans_are_ignored(): void
    {
        Employee::factory()->create(['machine_pin' => '21']);
        $events = [$this->event('21', '2026-11-03 07:50:00')];

        $this->ingestor->ingest($this->machine, $events);
        $result = $this->ingestor->ingest($this->machine, $events);

        $this->assertSame(1, $result['duplicates']);
    }

    public function test_unmapped_scans_are_kept_and_linked_once_hrd_sets_the_machine_id(): void
    {
        $result = $this->ingestor->ingest($this->machine, [$this->event('99', '2026-11-03 07:45:00')]);
        $this->assertSame(1, $result['unmapped']);

        $employee = Employee::factory()->create(['machine_pin' => '99']);

        $this->assertSame('07:45', Attendance::firstWhere('employee_id', $employee->id)->check_in_at->format('H:i'), 'Scan lama terhubung otomatis saat ID mesin diisi.');
        $this->assertSame(0, $this->ingestor->linkUnmappedLogs($employee), 'Tidak ada lagi scan yang belum terhubung.');
    }

    public function test_a_past_work_day_without_scans_becomes_absent(): void
    {
        $employee = Employee::factory()->create();

        $attendance = app(AttendanceProcessor::class)->process($employee, CarbonImmutable::parse('2026-11-03'));
        $weekend = app(AttendanceProcessor::class)->process($employee, CarbonImmutable::parse('2026-11-01'));

        $this->assertSame(AttendanceStatus::Absent, $attendance->status);
        $this->assertNull($weekend);
    }

    public function test_locked_attendance_is_not_overwritten_by_new_scans(): void
    {
        $employee = Employee::factory()->create(['machine_pin' => '22']);
        Attendance::create(['employee_id' => $employee->id, 'work_date' => '2026-11-03', 'status' => AttendanceStatus::Present, 'check_in_at' => '2026-11-03 07:30:00', 'is_locked' => true]);

        $this->ingestor->ingest($this->machine, [$this->event('22', '2026-11-03 09:00:00')]);

        $this->assertSame('07:30', Attendance::firstWhere('employee_id', $employee->id)->check_in_at->format('H:i'));
    }

    public function test_field_employee_clocks_in_and_out_with_gps(): void
    {
        $employee = Employee::factory()->field()->create();
        $service = app(GpsAttendanceService::class);

        CarbonImmutable::setTestNow('2026-11-04 07:58:00');
        $service->clock($employee, 'in', -6.2, 106.8, 15, false, 'device-1');

        CarbonImmutable::setTestNow('2026-11-04 11:00:00');
        $attendance = $service->clock($employee, 'out', -6.21, 106.81, 20, false, 'device-1');

        $this->assertSame('07:58', $attendance->check_in_at->format('H:i'));
        $this->assertSame('11:00', $attendance->check_out_at->format('H:i'), 'Pulang lebih awal dari pertengahan shift tetap tercatat sebagai pulang.');
        $this->assertSame(AttendanceSource::Gps, $attendance->check_out_source);
        $this->assertEquals(-6.21, (float) $attendance->check_out_latitude);
    }

    public function test_gps_is_refused_for_fake_location_and_for_office_staff_clocking_in(): void
    {
        $service = app(GpsAttendanceService::class);

        try {
            $service->clock(Employee::factory()->field()->create(), 'in', -6.2, 106.8, 10, true, 'device-1');
            $this->fail('Fake GPS seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('fake GPS', $exception->getMessage());
        }

        $this->expectExceptionMessage('Absen masuk Anda lewat mesin di kantor');
        $service->clock(Employee::factory()->create(), 'in', -6.2, 106.8, 10, false, 'device-1');
    }

    /**
     * @return array{userId: string, timestamp: string, punch: int}
     */
    private function event(string $pin, string $time): array
    {
        return ['userId' => $pin, 'timestamp' => CarbonImmutable::parse($time, 'Asia/Jakarta')->toIso8601String(), 'punch' => 0];
    }
}
