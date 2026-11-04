<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceSource;
use App\Enums\PositionLevel;
use App\Models\Announcement;
use App\Models\AttendanceLog;
use App\Models\AttendanceMachine;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\User;
use App\Services\AttendanceProcessor;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private Employee $manager;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 08:30:00');
        Notification::fake();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->manager = Employee::factory()->create([
            'user_id' => User::factory(),
            'position_id' => Position::factory()->level(PositionLevel::Manager),
        ]);
        $this->staff = Employee::factory()->field()->create([
            'nik' => 'TGR-0012',
            'user_id' => User::factory()->state(['password' => 'rahasia123']),
            'supervisor_id' => $this->manager->id,
        ]);
        LeaveBalance::create(['employee_id' => $this->staff->id, 'year' => 2026, 'entitled_days' => 12]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_login_with_nik_binds_the_phone_and_refuses_a_second_phone(): void
    {
        $this->postJson(route('api.v1.auth.login'), $this->credentials('hp-satu'))
            ->assertOk()
            ->assertJsonPath('employee.nik', 'TGR-0012')
            ->assertJsonPath('employee.leave_balance.remaining_days', 12)
            ->assertJsonPath('employee.can_submit_overtime', false);

        $this->postJson(route('api.v1.auth.login'), $this->credentials('hp-dua'))
            ->assertForbidden()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'terikat ke HP lain'));
    }

    public function test_wrong_password_is_rejected_with_a_generic_message(): void
    {
        $this->postJson(route('api.v1.auth.login'), [...$this->credentials('hp-satu'), 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Email/NIK atau kata sandi salah.');
    }

    public function test_requests_from_another_device_are_blocked_even_with_a_valid_token(): void
    {
        $token = $this->postJson(route('api.v1.auth.login'), $this->credentials('hp-satu'))->json('token');

        $this->withToken($token)->withHeader('X-Device-Id', 'hp-lain')->getJson(route('api.v1.me'))->assertForbidden();
        $this->withToken($token)->withHeader('X-Device-Id', 'hp-satu')->getJson(route('api.v1.me'))->assertOk();
    }

    public function test_deactivated_account_is_blocked_even_with_a_valid_token(): void
    {
        $this->staff->user->update(['is_active' => false]);

        $this->asStaff()->getJson(route('api.v1.me'))->assertForbidden()->assertJsonPath('message', 'Akun Anda sudah dinonaktifkan. Hubungi HRD.');
    }

    public function test_field_employee_clocks_in_with_gps(): void
    {
        $this->asStaff()->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'in', 'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 12, 'is_mock' => false,
        ])->assertOk()->assertJsonPath('data.status', 'terlambat')->assertJsonPath('data.late_minutes', 30);

        $this->asStaff()->getJson(route('api.v1.attendances.index'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_field_employee_cannot_clock_in_twice(): void
    {
        $clockIn = ['direction' => 'in', 'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 12, 'is_mock' => false];
        $this->asStaff()->postJson(route('api.v1.attendances.clock'), $clockIn)->assertOk();

        $this->asStaff()->postJson(route('api.v1.attendances.clock'), $clockIn)
            ->assertUnprocessable()->assertJsonPath('message', 'Anda sudah absen masuk hari ini pukul 08:30.');
    }

    public function test_weak_gps_signal_is_refused_like_customer_visits(): void
    {
        $this->asStaff()->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'in', 'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 150, 'is_mock' => false,
        ])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, '100 meter'));
    }

    public function test_office_employee_clocks_out_from_the_phone_after_a_machine_check_in(): void
    {
        $technician = Employee::factory()->create(['user_id' => User::factory(), 'machine_pin' => '77']);
        AttendanceLog::create(['employee_id' => $technician->id, 'source' => AttendanceSource::Machine, 'scanned_at' => '2026-11-04 07:55:00', 'punch_code' => '0']);
        app(AttendanceProcessor::class)->process($technician, CarbonImmutable::parse('2026-11-04'));
        CarbonImmutable::setTestNow('2026-11-04 17:10:00');

        $this->asEmployee($technician)->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'in', 'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10, 'is_mock' => false,
        ])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'hanya bisa absen pulang'));

        $this->asEmployee($technician)->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'out', 'latitude' => -6.25, 'longitude' => 106.9, 'accuracy' => 10, 'is_mock' => false,
        ])->assertOk()
            ->assertJsonPath('data.check_in_source', 'mesin')
            ->assertJsonPath('data.check_out_source', 'gps')
            ->assertJsonPath('data.check_out_at', fn (string $time): bool => str_contains($time, 'T17:10'));
    }

    public function test_machine_and_gps_employee_can_clock_in_from_the_phone_when_the_machine_is_down(): void
    {
        $employee = Employee::factory()->machineAndGps()->create(['user_id' => User::factory(), 'machine_pin' => '78']);

        $this->asEmployee($employee)->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'in', 'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10, 'is_mock' => false,
        ])->assertOk()->assertJsonPath('data.check_in_source', 'gps');

        CarbonImmutable::setTestNow('2026-11-04 17:05:00');
        AttendanceLog::create(['employee_id' => $employee->id, 'source' => AttendanceSource::Machine, 'scanned_at' => '2026-11-04 17:05:00', 'punch_code' => '1']);

        $attendance = app(AttendanceProcessor::class)->process($employee, CarbonImmutable::parse('2026-11-04'));
        $this->assertSame(AttendanceSource::Gps, $attendance->check_in_source);
        $this->assertSame(AttendanceSource::Machine, $attendance->check_out_source);

        $this->asEmployee($employee)->getJson(route('api.v1.me'))->assertJsonPath('data.attendance_mode', 'mesin_gps');
    }

    public function test_office_employee_without_machine_check_in_is_told_to_request_a_correction(): void
    {
        $technician = Employee::factory()->create(['user_id' => User::factory()]);

        $this->asEmployee($technician)->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'out', 'latitude' => -6.25, 'longitude' => 106.9, 'accuracy' => 10, 'is_mock' => false,
        ])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'koreksi absensi'));
    }

    public function test_fake_gps_returns_a_clear_error(): void
    {
        $this->asStaff()->postJson(route('api.v1.attendances.clock'), [
            'direction' => 'in', 'latitude' => -6.2, 'longitude' => 106.8, 'is_mock' => true,
        ])->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'fake GPS'));
    }

    public function test_sick_request_with_doctor_note_is_recorded_immediately(): void
    {
        $sick = LeaveType::factory()->sick()->create();

        $this->asStaff()->post(route('api.v1.requests.absence'), [
            'leave_type_id' => $sick->id,
            'start_date' => '2026-11-04',
            'end_date' => '2026-11-04',
            'reason' => 'Demam',
            'attachments' => [UploadedFile::fake()->image('skd.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'disetujui');
    }

    public function test_supervisor_sees_and_approves_the_request_from_the_inbox(): void
    {
        $leaveTypeId = LeaveType::factory()->create()->id;
        $this->asStaff()->postJson(route('api.v1.requests.absence'), [
            'leave_type_id' => $leaveTypeId, 'start_date' => '2026-11-09', 'end_date' => '2026-11-10', 'reason' => 'Mudik',
        ])->assertCreated()->assertJsonPath('data.days', 2);

        $manager = $this->manager->user;
        $manager->device()->create(['device_id' => 'hp-atasan']);
        $this->actingAs($manager, 'sanctum')->withHeader('X-Device-Id', 'hp-atasan');

        $stepId = $this->getJson(route('api.v1.approvals.index'))->assertOk()->assertJsonCount(1, 'data')->json('data.0.id');

        $this->postJson(route('api.v1.approvals.approve', $stepId))->assertOk()->assertJsonPath('data.status', 'menunggu');
        $this->postJson(route('api.v1.approvals.reject', $stepId), ['note' => 'Coba lagi'])->assertUnprocessable();
    }

    public function test_attendance_correction_can_be_submitted(): void
    {
        $this->asStaff()->postJson(route('api.v1.requests.correction'), [
            'work_date' => '2026-11-03', 'check_in_time' => '07:55', 'check_out_time' => '17:10', 'reason' => 'Lupa absen',
        ])->assertCreated()->assertJsonPath('data.kind', 'koreksi_absensi');
    }

    public function test_machine_bridge_posts_logs_with_its_key(): void
    {
        $machine = AttendanceMachine::factory()->create(['serial_number' => 'BRM9174960808']);
        $key = $machine->rotateApiKey();
        Employee::factory()->create(['machine_pin' => '5']);

        $payload = ['serial' => 'BRM9174960808', 'events' => [['userId' => '5', 'timestamp' => '2026-11-04T07:51:00+07:00', 'punch' => 0]]];

        $this->withToken('kunci-salah')->postJson(route('api.v1.machine.logs'), $payload)->assertUnauthorized();
        $this->withToken($key)->postJson(route('api.v1.machine.logs'), $payload)->assertOk()->assertJson(['accepted' => 1, 'duplicates' => 0]);
    }

    /**
     * @return array<string, string>
     */
    public function test_announcements_list_only_what_is_meant_for_the_employee(): void
    {
        Announcement::factory()->create(['title' => 'Untuk semua', 'published_at' => now()->subDay()]);
        Announcement::factory()->create(['title' => 'Disematkan', 'is_pinned' => true, 'published_at' => now()->subWeek()]);
        Announcement::factory()->create(['title' => 'Cabang lain', 'branch_id' => $this->manager->branch_id]);
        Announcement::factory()->draft()->create(['title' => 'Draf']);

        $this->asStaff()->getJson(route('api.v1.announcements.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Disematkan')
            ->assertJsonPath('data.1.title', 'Untuk semua')
            ->assertJsonPath('data.1.audience', 'Semua karyawan');
    }

    private function credentials(string $deviceId): array
    {
        return ['login' => 'TGR-0012', 'password' => 'rahasia123', 'device_id' => $deviceId, 'device_name' => 'Samsung A15'];
    }

    private function asStaff(): static
    {
        return $this->asEmployee($this->staff);
    }

    private function asEmployee(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-satu']);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-satu');
    }
}
