<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\DailyWorkerRecap;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\EmployeeRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\ApprovalWorkflow;
use App\Services\DailyWorkerPay;
use App\Services\EmployeeRequestService;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DailyWorkerPayTest extends TestCase
{
    use RefreshDatabase;

    /** Kamis 5 November 2026: HRD melapor periode Kamis 29 Oktober – Rabu 4 November. */
    private const REPORT_DAY = '2026-11-05 07:30:00';

    private const WEEK_START = '2026-10-29';

    private Employee $supervisor;

    private Employee $worker;

    private User $hrd;

    private User $director;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::REPORT_DAY);
        Storage::fake('local');
        $this->seed([RoleSeeder::class, LeaveTypeSeeder::class, ApprovalRuleSeeder::class]);

        $this->supervisor = $this->employee(PositionLevel::Kepala);
        $this->hrd = $this->employee(PositionLevel::Staff, [User::ROLE_HRD])->user;
        $this->director = $this->employee(PositionLevel::GeneralManager, [User::ROLE_DIRECTOR])->user;
        $this->finance = $this->employee(PositionLevel::Staff, [User::ROLE_FINANCE])->user;
        $this->worker = $this->employee(PositionLevel::Staff, [], ['employment_type' => EmploymentType::DailyWorker, 'supervisor_id' => $this->supervisor->id]);
        EmployeePayrollProfile::factory()->for($this->worker)->create(['base_salary' => 0, 'daily_wage' => 150_000, 'bank_account_number' => '1234567890']);
    }

    public function test_period_runs_thursday_to_wednesday_and_is_paid_on_saturday(): void
    {
        $days = app(DailyWorkerPay::class);

        $this->assertSame(self::WEEK_START, $days->lastClosedPeriodStart()->toDateString(), 'Kamis pagi melapor Kamis–Rabu minggu lalu.');
        $this->assertSame('2026-11-04', $days->periodEnd($days->lastClosedPeriodStart())->toDateString());
        $this->assertSame('2026-11-07', $days->payDateFor(CarbonImmutable::parse('2026-11-04'))->toDateString(), 'Transfer Sabtu pagi.');
        $this->assertSame('2026-10-22', $days->lastClosedPeriodStart(CarbonImmutable::parse('2026-11-04'))->toDateString(), 'Rabu 4 November masih periode berjalan.');
    }

    public function test_sick_with_doctor_letter_is_paid_and_hrd_decides_family_emergencies(): void
    {
        $this->presentOn(['2026-10-29', '2026-10-30', '2026-11-02']);
        $requests = app(EmployeeRequestService::class);

        $sick = $requests->submitAbsence($this->worker, $this->leaveType('SK'), CarbonImmutable::parse('2026-11-03'), CarbonImmutable::parse('2026-11-03'),
            'Demam, surat dokter terlampir', $this->worker->user, [UploadedFile::fake()->image('skd.jpg')]);
        $mourning = $this->approved($requests->submitAbsence($this->worker, $this->leaveType('CD'), CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-04'),
            'Ayah meninggal dunia', $this->worker->user));

        $this->assertSame(AttendanceStatus::Sick, Attendance::query()->whereDate('work_date', '2026-11-03')->sole()->status, 'Sakit tidak perlu approval.');
        $this->assertNotNull($sick->decided_at);

        $run = app(PayrollService::class)->create(PayFrequency::Weekly, CarbonImmutable::parse(self::WEEK_START), CarbonImmutable::parse(self::WEEK_START), CarbonImmutable::parse('2026-11-07'), $this->hrd);
        $line = $run->lines()->sole();

        $this->assertSame(4, $line->days_worked, '3 hari hadir + 1 hari sakit dengan surat dokter.');
        $this->assertSame(600_000, $line->base_pay);
        $this->assertStringContainsString('menunggu keputusan HRD', (string) $line->calculation_note);
        $this->assertRefused('Putuskan dulu', fn () => app(PayrollService::class)->finalize($run, $this->hrd));
        $this->assertRefused('hanya oleh HRD', fn () => app(DailyWorkerPay::class)->decide($mourning, true, null, $this->supervisor->user));

        app(DailyWorkerPay::class)->decide($mourning, true, 'Duka orang tua kandung', $this->hrd);
        app(PayrollService::class)->generate($run, $this->hrd);
        $line->refresh();

        $this->assertSame(5, $line->days_worked);
        $this->assertSame(750_000, $line->net_pay);
        $this->assertStringContainsString('Sakit dengan surat dokter 1 hari dibayar', (string) $line->calculation_note);

        Notification::fake();
        app(PayrollService::class)->finalize($run, $this->hrd);

        Notification::assertSentTo([$this->finance, $this->director], ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'Harian Lepas')
            && str_contains((string) $notice->body, 'Rp750.000') && str_contains((string) $notice->body, 'Sabtu'));
        $this->assertRefused('sudah dilaporkan ke Finance', fn () => app(DailyWorkerPay::class)->decide($mourning->refresh(), false, null, $this->hrd));

        app(PayrollService::class)->markPaid($run, $this->finance, CarbonImmutable::parse('2026-11-07'), 'KBB-001');
        $this->assertSame(PayrollStatus::Paid, $run->refresh()->status);
    }

    public function test_unpaid_leave_and_sick_without_letter_are_not_paid(): void
    {
        $this->presentOn(['2026-10-29']);
        $permission = $this->approved(app(EmployeeRequestService::class)->submitAbsence($this->worker, $this->leaveType('IZ'), CarbonImmutable::parse('2026-10-30'), CarbonImmutable::parse('2026-10-30'),
            'Urus KTP', $this->worker->user));
        app(DailyWorkerPay::class)->decide($permission, false, null, $this->hrd);
        Attendance::factory()->create(['employee_id' => $this->worker->id, 'work_date' => '2026-11-02', 'status' => AttendanceStatus::Sick]);

        $summary = app(DailyWorkerPay::class)->summarize($this->worker, CarbonImmutable::parse(self::WEEK_START), CarbonImmutable::parse('2026-11-04'));

        $this->assertSame(1, $summary['paid_days']);
        $this->assertSame('Izin Keperluan Pribadi (tidak dibayar)', $summary['days'][1]['label']);
        $this->assertSame('Sakit tanpa SKD', $summary['days'][4]['label']);

        Setting::put('daily_worker.pay_sick_with_letter', false);
        $sick = app(EmployeeRequestService::class)->submitAbsence($this->worker, $this->leaveType('SK'), CarbonImmutable::parse('2026-11-03'), CarbonImmutable::parse('2026-11-03'),
            'Demam', $this->worker->user, [UploadedFile::fake()->image('skd.jpg')]);
        $this->assertNotNull($sick);
        $this->assertSame(1, app(DailyWorkerPay::class)->summarize($this->worker, CarbonImmutable::parse(self::WEEK_START), CarbonImmutable::parse('2026-11-04'))['paid_days'], 'Bisa dimatikan di Pengaturan Umum.');
    }

    public function test_worker_without_payroll_data_uses_the_default_wage_and_settings_move_the_period(): void
    {
        $newcomer = $this->employee(PositionLevel::Staff, [], ['employment_type' => EmploymentType::DailyWorker]);
        Attendance::factory()->create(['employee_id' => $newcomer->id, 'work_date' => '2026-10-29', 'status' => AttendanceStatus::Present]);

        $run = app(PayrollService::class)->create(PayFrequency::Weekly, CarbonImmutable::parse(self::WEEK_START), CarbonImmutable::parse(self::WEEK_START), CarbonImmutable::parse('2026-11-07'), $this->hrd);
        $line = $run->lines()->where('employee_id', $newcomer->id)->sole();

        $this->assertSame(150_000, $line->base_pay);
        $this->assertStringContainsString('tarif bawaan Rp150.000', (string) $line->calculation_note);
        $this->assertRefused('Penggajian hanya dapat', fn () => app(PayrollService::class)->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-28'), $this->hrd));

        Setting::put('daily_worker.period_start_weekday', 5);
        Setting::put('daily_worker.default_wage', 175_000);

        $this->assertRefused('dimulai hari Jumat dan berakhir hari Kamis', fn () => app(PayrollService::class)->create(PayFrequency::Weekly, CarbonImmutable::parse('2026-11-05'), CarbonImmutable::parse('2026-11-05'), CarbonImmutable::parse('2026-11-14'), $this->hrd));
        $this->assertSame(175_000, app(DailyWorkerPay::class)->wageFor(null));
    }

    public function test_hrd_reports_from_the_recap_page_and_management_can_view_it(): void
    {
        $this->presentOn(['2026-10-29', '2026-10-30']);
        $permission = $this->approved(app(EmployeeRequestService::class)->submitAbsence($this->worker, $this->leaveType('CN'), CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-02'),
            'Menikah', $this->worker->user));

        $this->actingAs($this->hrd);
        $this->get('/rekap-harian-lepas')->assertOk()->assertSee($this->worker->name)->assertSee('Menunggu keputusan HRD')->assertSee('Rp300.000');

        Livewire::test(DailyWorkerRecap::class)
            ->callAction('decide', ['paid' => '1', 'note' => 'Menikah, dibayar 1 hari'], ['request' => $permission->id])
            ->assertHasNoActionErrors()
            ->assertSee('Rp450.000')
            ->callAction('download')
            ->assertFileDownloaded('rekap-harian-lepas-20261029.xlsx')
            ->callAction('createRun')
            ->assertHasNoActionErrors();

        $run = PayrollRun::sole();
        $this->assertTrue($permission->refresh()->daily_worker_paid);
        $this->assertSame('2026-11-07', $run->pay_date->toDateString());
        $this->assertSame(450_000, $run->lines()->sole()->net_pay);

        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])
            ->assertActionVisible('finalize')
            ->callAction('finalize')
            ->assertHasNoActionErrors();
        $this->assertSame(PayrollStatus::Final, $run->refresh()->status);

        foreach ([$this->director, $this->finance] as $viewer) {
            $this->actingAs($viewer);
            $this->get('/rekap-harian-lepas')->assertOk()->assertSee($this->worker->name);
        }

        $this->actingAs($this->finance);
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertActionVisible('markPaid')->assertActionHidden('finalize');

        $this->actingAs($this->worker->user);
        $this->get('/rekap-harian-lepas')->assertForbidden();
    }

    public function test_hrd_only_sees_the_weekly_form_and_decides_from_the_request_page(): void
    {
        $this->actingAs($this->hrd);
        Livewire::test(ListPayrollRuns::class)
            ->mountAction('createPayroll')
            ->assertActionDataSet(['frequency' => PayFrequency::Weekly->value, 'period_start' => self::WEEK_START, 'pay_date' => '2026-11-07']);

        $leave = app(EmployeeRequestService::class)->submitAbsence($this->worker, $this->leaveType('CD'), CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-09'),
            'Kakek meninggal', $this->worker->user);

        $this->get('/pengajuan/'.$leave->id)->assertOk()->assertSee('Menunggu keputusan HRD');
    }

    public function test_reminder_goes_to_hrd_only_on_report_day(): void
    {
        Notification::fake();

        $this->artisan('harian-lepas:ingatkan')->assertSuccessful();
        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains((string) $notice->body, '29 Okt'));
        Notification::assertNotSentTo($this->finance, ActivityNotice::class);

        Notification::fake();
        $this->travelTo('2026-11-06 07:30:00');
        $this->artisan('harian-lepas:ingatkan')->assertSuccessful();
        Notification::assertNothingSent();
    }

    /**
     * @param  list<string>  $dates
     */
    private function presentOn(array $dates): void
    {
        foreach ($dates as $date) {
            Attendance::factory()->create(['employee_id' => $this->worker->id, 'work_date' => $date, 'status' => AttendanceStatus::Present]);
        }
    }

    private function leaveType(string $code): LeaveType
    {
        return LeaveType::query()->where('code', $code)->sole();
    }

    private function approved(EmployeeRequest $request): EmployeeRequest
    {
        $workflow = app(ApprovalWorkflow::class);
        $workflow->approve($request->refresh()->load('approvalSteps')->currentStep(), $this->supervisor->user);
        $workflow->approve($request->refresh()->load('approvalSteps')->currentStep(), $this->hrd);

        return $request->refresh();
    }

    private function assertRefused(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Seharusnya ditolak: {$message}");
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $attributes
     */
    private function employee(PositionLevel $level, array $roles = [], array $attributes = []): Employee
    {
        $employee = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory()->level($level),
            ...$attributes,
        ]);

        foreach ($roles as $role) {
            $employee->user->assignRole($role);
        }

        return $employee;
    }
}
