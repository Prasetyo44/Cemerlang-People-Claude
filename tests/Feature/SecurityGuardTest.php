<?php

namespace Tests\Feature;

use App\Enums\AttendanceSource;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\SecurityClock;
use App\Filament\Resources\SecurityAttendances\Pages\ManageSecurityAttendances;
use App\Filament\Resources\SecurityGuards\Pages\ManageSecurityGuards;
use App\Models\AttendanceLog;
use App\Models\AttendanceMachine;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\Shift;
use App\Models\User;
use App\Services\MachineLogIngestor;
use App\Services\ReportExport;
use App\Services\SecurityAttendanceService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityGuardTest extends TestCase
{
    use RefreshDatabase;

    private SecurityAttendanceService $service;

    private User $hrd;

    private Branch $branch;

    private SecurityGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->service = app(SecurityAttendanceService::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->branch = Branch::factory()->create(['latitude' => -6.1783, 'longitude' => 106.6319, 'radius_m' => 150]);
        $nightShift = Shift::factory()->create(['name' => 'Malam', 'start_time' => '20:00', 'end_time' => '05:00', 'late_tolerance_minutes' => 5]);
        $this->guard = SecurityGuard::factory()->create(['branch_id' => $this->branch->id, 'shift_id' => $nightShift->id, 'machine_pin' => '9001']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_gps_clock_records_a_night_shift_across_midnight_and_checks_the_location(): void
    {
        CarbonImmutable::setTestNow('2026-10-27 20:12:00');

        try {
            $this->service->clockByGps($this->guard, 'in', -6.1900, 106.6319, 10);
            $this->fail('Di luar lokasi jaga.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('lokasi jaga', $exception->getMessage());
        }

        $attendance = $this->service->clockByGps($this->guard, 'in', -6.1784, 106.6320, 10);
        $this->assertSame(12, $attendance->late_minutes);

        CarbonImmutable::setTestNow('2026-10-28 05:03:00');
        $this->service->clockByGps($this->guard, 'out', -6.1783, 106.6319, 10);

        $attendance->refresh();
        $this->assertSame('2026-10-27', $attendance->work_date->toDateString());
        $this->assertSame('8 j 51 m', $attendance->durationLabel());
    }

    public function test_cannot_clock_in_twice_or_out_without_clocking_in(): void
    {
        CarbonImmutable::setTestNow('2026-10-27 19:58:00');

        try {
            $this->service->clockByGps($this->guard, 'out', -6.1783, 106.6319, 10);
            $this->fail('Belum absen masuk.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Belum ada absen masuk', $exception->getMessage());
        }

        $this->service->clockByGps($this->guard, 'in', -6.1783, 106.6319, 10);
        $this->assertSame(0, SecurityAttendance::query()->sole()->late_minutes);

        $this->expectExceptionMessage('masih tercatat jaga');
        $this->service->clockByGps($this->guard, 'in', -6.1783, 106.6319, 10);
    }

    public function test_machine_scans_open_and_close_the_shift_and_never_touch_employee_attendance(): void
    {
        CarbonImmutable::setTestNow('2026-10-28 09:00:00');
        $machine = AttendanceMachine::factory()->create();

        $result = app(MachineLogIngestor::class)->ingest($machine, [
            ['userId' => '9001', 'timestamp' => '2026-10-27T19:55:00+07:00', 'punch' => 0],
            ['userId' => '9001', 'timestamp' => '2026-10-27T20:01:00+07:00', 'punch' => 0],
            ['userId' => '9001', 'timestamp' => '2026-10-28T05:04:00+07:00', 'punch' => 1],
        ]);

        $this->assertSame(0, $result['unmapped'], 'PIN petugas bukan PIN tak dikenal.');
        $attendance = SecurityAttendance::query()->sole();
        $this->assertSame('19:55', $attendance->check_in_at->format('H:i'), 'Scan ganda 6 menit kemudian diabaikan.');
        $this->assertSame('05:04', $attendance->check_out_at->format('H:i'));
        $this->assertSame(AttendanceSource::Machine, $attendance->check_out_source);
        $this->assertSame(3, AttendanceLog::query()->whereNull('employee_id')->count());

        app(MachineLogIngestor::class)->ingest($machine, [['userId' => '9001', 'timestamp' => '2026-10-28T05:04:00+07:00', 'punch' => 1]]);
        $this->assertSame(1, SecurityAttendance::query()->count(), 'Kiriman ulang tidak membuat giliran baru.');
    }

    public function test_hrd_records_manually_without_overlap_and_creates_the_login(): void
    {
        CarbonImmutable::setTestNow('2026-10-29 10:00:00');

        $this->service->recordManually($this->guard, ['check_in_at' => '2026-10-27 20:00', 'check_out_at' => '2026-10-28 05:00', 'note' => 'HP mati'], $this->hrd);

        try {
            $this->service->recordManually($this->guard, ['check_in_at' => '2026-10-28 04:00', 'check_out_at' => '2026-10-28 08:00', 'note' => 'Dobel'], $this->hrd);
            $this->fail('Bertabrakan.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('bertabrakan', $exception->getMessage());
        }

        $user = $this->service->createLogin($this->guard, 'petugas@contoh.test', 'rahasia123', $this->hrd);
        $this->assertTrue($user->isSecurityGuard());
        $this->assertSame($this->guard->id, $user->securityGuard->id);

        $this->guard->update(['is_active' => false]);
        $this->assertFalse($user->refresh()->is_active, 'Petugas nonaktif, akunnya ikut nonaktif.');

        $employee = User::factory()->create();
        $this->expectExceptionMessage('Hanya HRD');
        $this->service->recordManually($this->guard, ['check_in_at' => '2026-10-28 20:00', 'note' => 'Coba'], $employee);
    }

    public function test_guard_account_only_sees_the_clock_page(): void
    {
        $user = $this->service->createLogin($this->guard, 'petugas@contoh.test', 'rahasia123', $this->hrd);
        $this->actingAs($user);

        $this->get('/')->assertRedirect(SecurityClock::getUrl());
        $this->get('/absensi')->assertRedirect(SecurityClock::getUrl());
        $this->get(SecurityClock::getUrl())->assertOk()->assertSee($this->guard->name)->assertSee('Absen masuk')->assertDontSee('Data Karyawan');

        CarbonImmutable::setTestNow(now()->setTime(20, 0));
        Livewire::test(SecurityClock::class)
            ->call('clock', 'in', -6.1783, 106.6319, 8)
            ->assertNotified()
            ->assertSee('Absen pulang');

        $this->assertSame(AttendanceSource::Gps, SecurityAttendance::query()->sole()->check_in_source);

        $this->flushSession();
        $this->actingAs($this->hrd)->get(SecurityClock::getUrl())->assertForbidden();
    }

    public function test_web_pages_and_vendor_report(): void
    {
        $this->actingAs($this->hrd);
        CarbonImmutable::setTestNow('2026-10-29 10:00:00');

        Livewire::test(ManageSecurityGuards::class)
            ->callAction('create', data: ['name' => 'Bambang', 'guard_code' => 'GAS-01', 'vendor_name' => 'PT Garda', 'machine_pin' => '77'])
            ->assertHasNoActionErrors();

        Employee::factory()->create(['machine_pin' => '55']);
        Livewire::test(ManageSecurityGuards::class)
            ->callAction('create', data: ['name' => 'Yusuf', 'guard_code' => 'GAS-02', 'vendor_name' => 'PT Garda', 'machine_pin' => '55'])
            ->assertHasActionErrors(['machine_pin']);

        Livewire::test(ManageSecurityAttendances::class)
            ->callAction('create', data: ['security_guard_id' => $this->guard->id, 'check_in_at' => '2026-10-28 20:30', 'check_out_at' => '2026-10-29 05:00', 'note' => 'Lupa absen'])
            ->assertHasNoActionErrors();

        $attendance = SecurityAttendance::query()->sole();
        $this->assertSame(30, $attendance->late_minutes);

        $sheets = app(ReportExport::class)->sheets(ReportExport::SECURITY, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));
        $this->assertSame([$this->guard->vendor_name, $this->guard->guard_code, $this->guard->name, 1, 8.5, 1, 30, 0], $sheets['Per Petugas'][1]);
    }
}
