<?php

namespace Tests\Feature;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AttendanceAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_closing_yesterday_marks_only_employees_without_any_scan_as_absent(): void
    {
        CarbonImmutable::setTestNow('2026-11-05 07:00:00');
        $present = Employee::factory()->create(['machine_pin' => '1']);
        $absent = Employee::factory()->create();
        $newHire = Employee::factory()->create(['join_date' => '2026-11-10']);
        $inactive = Employee::factory()->create(['is_active' => false]);
        AttendanceLog::create(['employee_id' => $present->id, 'source' => AttendanceSource::Machine, 'scanned_at' => '2026-11-04 07:58:00', 'punch_code' => '0']);

        $this->artisan('absensi:tutup-hari')->expectsOutputToContain('1 karyawan baru tercatat Alpa')->assertSuccessful();

        $this->assertSame(AttendanceStatus::Absent, $this->statusOf($absent, '2026-11-04'));
        $this->assertSame(AttendanceStatus::Present, $this->statusOf($present, '2026-11-04'));
        $this->assertNull($this->statusOf($newHire, '2026-11-04'));
        $this->assertNull($this->statusOf($inactive, '2026-11-04'));
    }

    public function test_weekends_and_holidays_are_not_marked_absent(): void
    {
        CarbonImmutable::setTestNow('2026-11-10 07:00:00');
        $employee = Employee::factory()->create();
        Holiday::create(['date' => '2026-11-09', 'name' => 'Libur contoh']);

        $this->artisan('absensi:tutup-hari', ['tanggal' => '2026-11-08'])->assertSuccessful();
        $this->artisan('absensi:tutup-hari', ['tanggal' => '2026-11-09'])->assertSuccessful();

        $this->assertSame(0, Attendance::query()->where('employee_id', $employee->id)->count());
    }

    public function test_today_cannot_be_closed_yet(): void
    {
        CarbonImmutable::setTestNow('2026-11-05 07:00:00');

        $this->artisan('absensi:tutup-hari', ['tanggal' => '2026-11-05'])->assertFailed();
    }

    public function test_employee_who_forgot_to_clock_out_is_reminded_once(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-11-04 07:55:00');
        $employee = Employee::factory()->field()->create(['user_id' => User::factory()]);
        AttendanceLog::create(['employee_id' => $employee->id, 'source' => AttendanceSource::Gps, 'scanned_at' => '2026-11-04 07:55:00', 'punch_code' => AttendanceProcessor::GPS_IN]);
        app(AttendanceProcessor::class)->process($employee, CarbonImmutable::parse('2026-11-04'));

        CarbonImmutable::setTestNow('2026-11-04 17:30:00');
        $this->artisan('absensi:ingatkan-pulang')->assertSuccessful();
        Notification::assertNothingSent();

        CarbonImmutable::setTestNow('2026-11-04 18:05:00');
        $this->artisan('absensi:ingatkan-pulang')->assertSuccessful();
        $this->artisan('absensi:ingatkan-pulang')->assertSuccessful();

        Notification::assertSentToTimes($employee->user, ActivityNotice::class, 1);
        Notification::assertSentTo($employee->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === 'Belum absen pulang'
            && str_contains((string) $notice->body, '17:00'));
    }

    public function test_employee_who_already_clocked_out_gets_no_reminder(): void
    {
        Notification::fake();
        CarbonImmutable::setTestNow('2026-11-04 18:05:00');
        $employee = Employee::factory()->create(['user_id' => User::factory(), 'machine_pin' => '5']);
        AttendanceLog::create(['employee_id' => $employee->id, 'source' => AttendanceSource::Machine, 'scanned_at' => '2026-11-04 07:55:00', 'punch_code' => '0']);
        AttendanceLog::create(['employee_id' => $employee->id, 'source' => AttendanceSource::Machine, 'scanned_at' => '2026-11-04 17:02:00', 'punch_code' => '1']);
        app(AttendanceProcessor::class)->process($employee, CarbonImmutable::parse('2026-11-04'));

        $this->artisan('absensi:ingatkan-pulang')->assertSuccessful();

        Notification::assertNothingSent();
    }

    private function statusOf(Employee $employee, string $date): ?AttendanceStatus
    {
        return Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first()?->status;
    }
}
