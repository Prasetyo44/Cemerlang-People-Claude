<?php

namespace Tests\Feature;

use App\Enums\ApprovalStepStatus;
use App\Enums\ApproverType;
use App\Enums\AttendanceStatus;
use App\Enums\LeaveCategory;
use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Filament\Resources\EmployeeRequests\Pages\CreateEmployeeRequest;
use App\Http\Resources\LeaveTypeResource;
use App\Models\ApprovalRule;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\ApprovalNeeded;
use App\Services\EmployeeRequestService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

class ApprovalFlowTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeRequestService $service;

    private Shift $shift;

    private Department $department;

    private Employee $manager;

    private Employee $staff;

    private User $hrdUser;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-02 09:00:00');
        Notification::fake();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->service = app(EmployeeRequestService::class);
        $this->shift = Shift::factory()->create();
        $this->department = Department::factory()->create();

        $this->manager = $this->employeeWithUser(PositionLevel::Manager);
        $this->staff = $this->employeeWithUser(PositionLevel::Staff, $this->manager);

        $hrd = $this->employeeWithUser(PositionLevel::Staff, $this->manager);
        $this->hrdUser = $hrd->user;
        $this->hrdUser->assignRole(User::ROLE_HRD);

        LeaveBalance::create(['employee_id' => $this->staff->id, 'year' => 2026, 'entitled_days' => 12]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_annual_leave_goes_to_supervisor_then_hrd_and_deducts_balance(): void
    {
        $leave = LeaveType::factory()->create();

        $request = $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-09'), $this->date('2026-11-11'), 'Acara keluarga', $this->staff->user);

        $this->assertSame(RequestStatus::Pending, $request->status);
        $this->assertSame(3.0, $request->days);
        $this->assertSame(['Atasan', 'HRD'], $request->approvalSteps->pluck('label')->all());
        $this->assertSame($this->manager->id, $request->currentStep()->approver_employee_id);
        Notification::assertSentTo($this->manager->user, ApprovalNeeded::class);

        $request = $this->service->approve($request->currentStep(), $this->manager->user);
        $this->assertSame(RequestStatus::Pending, $request->status);
        Notification::assertSentTo($this->hrdUser, ApprovalNeeded::class);

        $request = $this->service->approve($request->currentStep(), $this->hrdUser, 'OK');

        $this->assertSame(RequestStatus::Approved, $request->status);
        $this->assertSame(3.0, LeaveBalance::firstWhere('employee_id', $this->staff->id)->used_days);
        $this->assertSame(3, Attendance::where('employee_id', $this->staff->id)->where('status', AttendanceStatus::Leave)->count());
    }

    public function test_leave_skips_weekends_and_holidays_when_counting_days(): void
    {
        $leave = LeaveType::factory()->create();
        Holiday::create(['date' => '2026-11-10', 'name' => 'Hari Pahlawan (contoh)']);

        $request = $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-06'), $this->date('2026-11-10'), 'Liburan', $this->staff->user);

        $this->assertSame(2.0, $request->days);
    }

    public function test_leave_is_refused_when_balance_is_not_enough_including_pending_requests(): void
    {
        $leave = LeaveType::factory()->create();
        LeaveBalance::where('employee_id', $this->staff->id)->update(['entitled_days' => 4]);

        $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-09'), $this->date('2026-11-11'), 'Pertama', $this->staff->user);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Saldo cuti tidak cukup');

        $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-16'), $this->date('2026-11-17'), 'Kedua', $this->staff->user);
    }

    public function test_overlapping_dates_are_refused(): void
    {
        $leave = LeaveType::factory()->create();
        $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-09'), $this->date('2026-11-11'), 'Pertama', $this->staff->user);

        $this->expectExceptionMessage('Tanggal bentrok');

        $this->service->submitAbsence($this->staff, LeaveType::factory()->permission()->create(), $this->date('2026-11-11'), $this->date('2026-11-11'), 'Kedua', $this->staff->user);
    }

    public function test_sick_leave_needs_doctor_note_and_is_recorded_without_approval(): void
    {
        $sick = LeaveType::factory()->sick()->create();

        try {
            $this->service->submitAbsence($this->staff, $sick, $this->date('2026-11-02'), $this->date('2026-11-02'), 'Demam', $this->staff->user);
            $this->fail('Sakit tanpa SKD seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('wajib melampirkan', $exception->getMessage());
        }

        $request = $this->service->submitAbsence($this->staff, $sick, $this->date('2026-11-02'), $this->date('2026-11-03'), 'Demam', $this->staff->user, [UploadedFile::fake()->image('skd.jpg')]);

        $this->assertSame(RequestStatus::Approved, $request->status);
        $this->assertCount(0, $request->approvalSteps);
        $this->assertCount(1, $request->attachments);
        $this->assertSame(2, Attendance::where('employee_id', $this->staff->id)->where('status', AttendanceStatus::Sick)->count());
    }

    public function test_only_sick_leave_takes_a_photo_even_if_an_old_leave_type_was_marked_as_needing_one(): void
    {
        $maternity = LeaveType::factory()->create(['name' => 'Cuti Melahirkan', 'category' => LeaveCategory::Leave, 'deducts_balance' => false, 'requires_attachment' => true]);

        $request = $this->service->submitAbsence($this->staff, $maternity, $this->date('2026-11-02'), $this->date('2026-11-02'), 'Persalinan', $this->staff->user, [UploadedFile::fake()->image('foto.jpg')]);

        $this->assertCount(0, $request->attachments);
        $this->assertFalse($maternity->needsAttachment());
        $this->assertFalse((new LeaveTypeResource($maternity))->resolve()['requires_attachment']);
        $this->assertTrue(LeaveType::factory()->sick()->make()->needsAttachment());
    }

    public function test_form_error_messages_are_in_indonesian(): void
    {
        $errors = Validator::make(['reason' => ''], ['reason' => ['required']], [], ['reason' => 'alasan'])->errors();

        $this->assertSame('Alasan wajib diisi.', $errors->first('reason'));
    }

    public function test_web_form_asks_for_a_photo_only_for_sick_leave_and_always_needs_a_reason(): void
    {
        $fieldDuty = LeaveType::factory()->create(['name' => 'Dinas Luar Kantor', 'category' => LeaveCategory::FieldDuty, 'deducts_balance' => false]);
        $sick = LeaveType::factory()->sick()->create();

        Livewire::actingAs($this->staff->user)->test(CreateEmployeeRequest::class)
            ->fillForm(['leave_type_id' => $fieldDuty->id])
            ->assertFormFieldHidden('attachments')
            ->fillForm(['leave_type_id' => $fieldDuty->id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'reason' => ''])
            ->call('submit')
            ->assertHasFormErrors(['reason' => 'required']);

        Livewire::actingAs($this->staff->user)->test(CreateEmployeeRequest::class)
            ->fillForm(['leave_type_id' => $fieldDuty->id, 'start_date' => '2026-11-03', 'end_date' => '2026-11-03', 'reason' => 'Kunjungan pabrik pelanggan di Cikarang'])
            ->call('submit')
            ->assertHasNoFormErrors()
            ->assertRedirect();
        $this->assertSame(0, $this->staff->requests()->sole()->attachments()->count(), 'Dinas luar tidak perlu lampiran.');

        Livewire::actingAs($this->staff->user)->test(CreateEmployeeRequest::class)
            ->fillForm(['leave_type_id' => $sick->id])
            ->assertFormFieldVisible('attachments')
            ->fillForm(['leave_type_id' => $sick->id, 'start_date' => '2026-11-04', 'end_date' => '2026-11-04', 'reason' => 'Demam'])
            ->call('submit')
            ->assertHasFormErrors(['attachments' => 'required']);
    }

    public function test_leave_form_is_a_full_page_that_shows_the_remaining_balance(): void
    {
        $leave = LeaveType::factory()->create();
        $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-09'), $this->date('2026-11-10'), 'Acara keluarga', $this->staff->user);

        $this->actingAs($this->staff->user)->get(EmployeeRequestResource::getUrl('index'))
            ->assertOk()->assertSee(EmployeeRequestResource::getUrl('create'), false);
        $this->get(EmployeeRequestResource::getUrl('create'))
            ->assertOk()->assertSee('Ajukan cuti / izin / sakit')->assertSee('Sisa cuti tahunan 2026')->assertSee('10 hari');

        $this->assertSame(1, LeaveBalance::query()->count(), 'Membuka halaman tidak boleh membuat saldo baru.');
    }

    public function test_rejection_stops_the_flow_and_requires_a_reason(): void
    {
        $request = $this->service->submitAbsence($this->staff, LeaveType::factory()->create(), $this->date('2026-11-09'), $this->date('2026-11-09'), 'Urusan', $this->staff->user);

        try {
            $this->service->reject($request->currentStep(), $this->manager->user, ' ');
            $this->fail('Penolakan tanpa alasan seharusnya ditolak.');
        } catch (BusinessRuleException) {
        }

        $request = $this->service->reject($request->currentStep(), $this->manager->user, 'Sedang audit');

        $this->assertSame(RequestStatus::Rejected, $request->status);
        $this->assertSame(ApprovalStepStatus::Cancelled, $request->approvalSteps->last()->status);
        $this->assertSame(0.0, LeaveBalance::firstWhere('employee_id', $this->staff->id)->used_days);
    }

    public function test_only_the_assigned_approver_can_act_and_nobody_approves_their_own_request(): void
    {
        $request = $this->service->submitAbsence($this->staff, LeaveType::factory()->create(), $this->date('2026-11-09'), $this->date('2026-11-09'), 'Urusan', $this->staff->user);

        $this->assertFalse($this->service->canAct($request->currentStep(), $this->hrdUser));
        $this->assertFalse($this->service->canAct($request->currentStep(), $this->staff->user));

        $this->service->approve($request->currentStep(), $this->manager->user);
        $request->refresh();

        $this->staff->user->assignRole(User::ROLE_HRD);
        $this->assertFalse($this->service->canAct($request->currentStep(), $this->staff->user), 'HRD tidak boleh menyetujui cutinya sendiri.');
        $this->assertTrue($this->service->canAct($request->currentStep(), $this->hrdUser));
    }

    public function test_hrd_cancelling_an_approved_leave_restores_balance_and_attendance(): void
    {
        $request = $this->service->submitAbsence($this->staff, LeaveType::factory()->create(), $this->date('2026-11-09'), $this->date('2026-11-10'), 'Urusan', $this->staff->user);
        $request = $this->service->approve($request->currentStep(), $this->manager->user);
        $request = $this->service->approve($request->currentStep(), $this->hrdUser);

        try {
            $this->service->cancel($request, $this->staff->user, 'Tidak jadi');
            $this->fail('Karyawan tidak boleh membatalkan cuti yang sudah disetujui.');
        } catch (BusinessRuleException) {
        }

        $request = $this->service->cancel($request, $this->hrdUser, 'Tidak jadi berangkat');

        $this->assertSame(RequestStatus::Cancelled, $request->status);
        $this->assertSame(0.0, LeaveBalance::firstWhere('employee_id', $this->staff->id)->used_days);
        $this->assertSame(0, Attendance::where('employee_request_id', $request->id)->count());
    }

    public function test_missing_supervisor_gives_a_clear_message(): void
    {
        $orphan = $this->employeeWithUser(PositionLevel::Staff);

        $this->expectExceptionMessage('Atasan untuk '.$orphan->name.' belum diatur');

        $this->service->submitAbsence($orphan, LeaveType::factory()->permission()->create(), $this->date('2026-11-09'), $this->date('2026-11-09'), 'Urusan', $orphan->user);
    }

    public function test_department_rule_with_supervisor_chain_overrides_the_default_rule(): void
    {
        $gm = $this->employeeWithUser(PositionLevel::GeneralManager);
        $this->manager->update(['supervisor_id' => $gm->id]);

        $rule = ApprovalRule::create(['name' => 'Cuti bagian ini', 'request_kind' => RequestKind::Leave, 'department_id' => $this->department->id, 'priority' => 5]);
        $rule->steps()->create(['sort_order' => 1, 'label' => 'Berjenjang', 'approver_type' => ApproverType::SupervisorChainToLevel, 'position_level' => PositionLevel::GeneralManager]);

        $request = $this->service->submitAbsence($this->staff, LeaveType::factory()->create(), $this->date('2026-11-09'), $this->date('2026-11-09'), 'Urusan', $this->staff->user);

        $this->assertSame([$this->manager->id, $gm->id], $request->approvalSteps->pluck('approver_employee_id')->all());
    }

    public function test_first_supervisor_at_level_skips_lower_supervisors(): void
    {
        $gm = $this->employeeWithUser(PositionLevel::GeneralManager);
        $this->manager->update(['supervisor_id' => $gm->id]);

        $rule = ApprovalRule::query()->where('request_kind', RequestKind::Permission)->first();
        $rule->steps()->delete();
        $rule->steps()->create(['sort_order' => 1, 'label' => 'GM / Direksi', 'approver_type' => ApproverType::FirstSupervisorAtLevel, 'position_level' => PositionLevel::GeneralManager]);

        $request = $this->service->submitAbsence($this->staff, LeaveType::factory()->permission()->create(), $this->date('2026-11-09'), $this->date('2026-11-09'), 'Urusan', $this->staff->user);

        $this->assertSame([$gm->id], $request->approvalSteps->pluck('approver_employee_id')->all());
    }

    public function test_approved_attendance_correction_overrides_and_locks_the_day(): void
    {
        $request = $this->service->submitCorrection($this->staff, $this->date('2026-11-02'), CarbonImmutable::parse('2026-11-02 07:55'), CarbonImmutable::parse('2026-11-02 17:05'), 'Lupa scan mesin', $this->staff->user);
        $request = $this->service->approve($request->currentStep(), $this->manager->user);
        $this->service->approve($request->currentStep(), $this->hrdUser);

        $attendance = Attendance::firstWhere('employee_id', $this->staff->id);

        $this->assertTrue($attendance->is_locked);
        $this->assertSame(AttendanceStatus::Present, $attendance->status);
        $this->assertSame('07:55', $attendance->check_in_at->format('H:i'));
    }

    public function test_request_codes_are_sequential_per_kind_and_month(): void
    {
        $leave = LeaveType::factory()->create();

        $first = $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-09'), $this->date('2026-11-09'), 'A', $this->staff->user);
        $second = $this->service->submitAbsence($this->staff, $leave, $this->date('2026-11-16'), $this->date('2026-11-16'), 'B', $this->staff->user);

        $this->assertSame('CT/202611/0001', $first->code);
        $this->assertSame('CT/202611/0002', $second->code);
    }

    private function employeeWithUser(PositionLevel $level, ?Employee $supervisor = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $this->department->id,
            'position_id' => Position::factory()->level($level),
            'shift_id' => $this->shift->id,
            'supervisor_id' => $supervisor?->id,
        ]);
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }
}
