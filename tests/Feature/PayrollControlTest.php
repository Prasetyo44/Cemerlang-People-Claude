<?php

namespace Tests\Feature;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\PayFrequency;
use App\Enums\PayrollAdjustmentKind;
use App\Enums\PositionLevel;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\PayrollAdjustments\Pages\ManagePayrollAdjustments;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\PayrollRuns\RelationManagers\LinesRelationManager;
use App\Filament\Resources\PeriodLocks\Pages\ManagePeriodLocks;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\PeriodLock;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Services\EmployeeRequestService;
use App\Services\PayrollAdjustmentService;
use App\Services\PayrollService;
use App\Services\PeriodLockService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollControlTest extends TestCase
{
    use RefreshDatabase;

    private PeriodLockService $periodLocks;

    private User $hrd;

    private Employee $director;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-20 10:00:00');
        Notification::fake();
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);
        $this->periodLocks = app(PeriodLockService::class);

        $department = Department::factory()->create();
        $shift = Shift::factory()->create();
        $this->director = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => $department->id, 'position_id' => Position::factory()->level(PositionLevel::GeneralManager), 'shift_id' => $shift->id]);
        $this->director->user->assignRole(User::ROLE_DIRECTOR);
        $this->staff = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => $department->id, 'position_id' => Position::factory()->level(PositionLevel::Staff), 'shift_id' => $shift->id, 'supervisor_id' => $this->director->id]);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);

        EmployeePayrollProfile::factory()->for($this->staff)->create(['base_salary' => 6_000_000, 'fixed_allowance' => 0, 'bank_account_number' => '1234567890']);
        LeaveBalance::create(['employee_id' => $this->staff->id, 'year' => 2026, 'entitled_days' => 12]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_only_a_finished_month_without_pending_requests_can_be_closed(): void
    {
        $october = CarbonImmutable::parse('2026-10-01');
        $leave = app(EmployeeRequestService::class)->submitAbsence($this->staff, LeaveType::factory()->create(), CarbonImmutable::parse('2026-10-29'), CarbonImmutable::parse('2026-10-29'), 'Keperluan keluarga', $this->staff->user);

        $this->assertBusinessRule('masih menunggu', fn () => $this->periodLocks->close($october, 'Rekap sudah dicek', $this->hrd));
        $this->assertBusinessRule('belum selesai', fn () => $this->periodLocks->close(CarbonImmutable::parse('2026-11-01'), 'Rekap sudah dicek', $this->hrd));
        $this->assertBusinessRule('hanya oleh HRD', fn () => $this->periodLocks->close($october, 'Rekap sudah dicek', $this->staff->user));

        $leave->update(['status' => RequestStatus::Cancelled]);
        $this->periodLocks->close($october, 'Rekap sudah dicek', $this->hrd);

        $this->assertTrue($this->periodLocks->isClosed(CarbonImmutable::parse('2026-10-15')));
        $this->assertFalse($this->periodLocks->isClosed(CarbonImmutable::parse('2026-11-15')));
    }

    public function test_a_closed_month_locks_attendance_and_requests_until_reopened_with_a_reason(): void
    {
        $date = CarbonImmutable::parse('2026-10-14');
        $attendance = Attendance::query()->create(['employee_id' => $this->staff->id, 'work_date' => $date, 'status' => AttendanceStatus::Absent]);
        $this->periodLocks->close(CarbonImmutable::parse('2026-10-01'), 'Rekap sudah dicek', $this->hrd);

        AttendanceLog::query()->create(['employee_id' => $this->staff->id, 'source' => AttendanceSource::Machine, 'scanned_at' => $date->setTime(7, 55)]);
        app(AttendanceProcessor::class)->process($this->staff, $date);
        $this->assertSame(AttendanceStatus::Absent, $attendance->refresh()->status, 'Scan yang terlambat masuk tidak mengubah bulan yang ditutup.');
        $this->assertFalse($this->hrd->can('update', $attendance));

        $requests = app(EmployeeRequestService::class);
        $this->assertBusinessRule('sudah ditutup', fn () => $requests->submitCorrection($this->staff, $date, $date->setTime(7, 55), $date->setTime(17, 0), 'Lupa scan', $this->staff->user));

        $this->assertBusinessRule('minimal 10 karakter', fn () => $this->periodLocks->reopen(CarbonImmutable::parse('2026-10-01'), 'Koreksi', $this->hrd));
        $this->periodLocks->reopen(CarbonImmutable::parse('2026-10-01'), 'Koreksi absen Joko, BA/HRD/031', $this->hrd);

        $requests->submitCorrection($this->staff, $date, $date->setTime(7, 55), $date->setTime(17, 0), 'Lupa scan', $this->staff->user);
        $this->assertTrue($this->hrd->can('update', $attendance));
        $this->assertSame(['Periode dibuka kembali', 'Periode ditutup'], PeriodLock::query()->sole()->events->pluck('action')->all());
    }

    public function test_adjustments_flow_into_the_next_draft_slip(): void
    {
        $payroll = app(PayrollService::class);
        $adjustments = app(PayrollAdjustmentService::class);
        $october = $payroll->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'), CarbonImmutable::parse('2026-10-28'), $this->director->user);
        $octoberLine = $october->lines()->sole();

        $this->assertBusinessRule('masih draft', fn () => $adjustments->create($this->staff, $octoberLine, PayrollAdjustmentKind::Underpaid, 300_000, 'Lembur 12 Okt terlewat', $this->director->user));
        $payroll->finalize($october, $this->director->user);

        $this->assertBusinessRule('hanya dibuat oleh Direksi', fn () => $adjustments->create($this->staff, $octoberLine, PayrollAdjustmentKind::Underpaid, 300_000, 'Lembur 12 Okt terlewat', $this->hrd));
        $this->assertBusinessRule('gaji Anda sendiri', fn () => $adjustments->create($this->director, null, PayrollAdjustmentKind::Underpaid, 300_000, 'Bonus untuk diri sendiri', $this->director->user));

        $underpaid = $adjustments->create($this->staff, $octoberLine, PayrollAdjustmentKind::Underpaid, 300_000, 'Lembur 12 Okt terlewat', $this->director->user);
        $this->assertSame('Menunggu slip berikutnya', $underpaid->statusLabel());

        $november = $payroll->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-28'), $this->director->user);
        $line = $november->lines()->sole();
        $this->assertSame(300_000, $line->adjustment_addition);
        $this->assertSame(6_300_000, $line->gross_pay);

        $adjustments->create($this->staff, $octoberLine, PayrollAdjustmentKind::Overpaid, 100_000, 'Potongan koperasi Okt belum masuk', $this->director->user);
        $line->refresh();
        $this->assertSame(100_000, $line->adjustment_deduction, 'Koreksi baru langsung masuk draft yang sudah ada.');
        $netWithBoth = $line->net_pay;

        $adjustments->cancel($underpaid->refresh(), $this->director->user);
        $line->refresh();
        $this->assertSame(0, $line->adjustment_addition);
        $this->assertLessThan($netWithBoth, $line->net_pay);

        $payroll->finalize($november, $this->director->user);
        $overpaid = PayrollAdjustment::query()->whereNull('cancelled_at')->sole();
        $this->assertSame('Selesai di '.$november->code, $overpaid->statusLabel());
        $this->assertBusinessRule('tidak bisa dibatalkan', fn () => $adjustments->cancel($overpaid, $this->director->user));
    }

    public function test_web_pages_close_periods_and_create_adjustments(): void
    {
        $this->actingAs($this->hrd);
        Livewire::test(ManagePeriodLocks::class)
            ->assertCanSeeTableRecords(PeriodLock::query()->get())
            ->callTableAction('close', PeriodLock::query()->whereDate('month', '2026-10-01')->sole(), data: ['reason' => 'Rekap sudah dicek'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(12, PeriodLock::query()->count());
        $this->assertTrue($this->periodLocks->isClosed(CarbonImmutable::parse('2026-10-31')));

        $this->actingAs($this->director->user);
        $run = app(PayrollService::class)->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'), CarbonImmutable::parse('2026-10-28'), $this->director->user);
        app(PayrollService::class)->finalize($run, $this->director->user);

        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewPayrollRun::class])
            ->callTableAction('adjustLine', $run->lines()->sole(), data: ['kind' => 'kurang_bayar', 'amount' => 250_000, 'reason' => 'Lembur 12 Okt terlewat'])
            ->assertHasNoTableActionErrors();

        Livewire::test(ManagePayrollAdjustments::class)
            ->callAction('create', data: ['employee_id' => $this->staff->id, 'kind' => 'lebih_bayar', 'amount' => 50_000, 'reason' => 'Uang makan dobel 3 Okt'])
            ->assertHasNoActionErrors()
            ->assertCanSeeTableRecords(PayrollAdjustment::query()->get());

        $this->assertSame([250_000, 50_000], PayrollAdjustment::query()->orderBy('id')->pluck('amount')->all());
        $this->assertInstanceOf(PayrollRun::class, PayrollAdjustment::query()->first()->sourceLine->payrollRun);
    }

    private function assertBusinessRule(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Seharusnya ditolak: {$message}");
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
