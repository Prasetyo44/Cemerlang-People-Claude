<?php

namespace Tests\Feature;

use App\Enums\EmployeeLoanStatus;
use App\Enums\PayFrequency;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeLoans\Pages\ManageEmployeeLoans;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\EmployeeLoanService;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeLoanTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeLoanService $loans;

    private PayrollService $payroll;

    private Employee $director;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-20 10:00:00');
        Notification::fake();
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);
        $this->loans = app(EmployeeLoanService::class);
        $this->payroll = app(PayrollService::class);

        $department = Department::factory()->create();
        $shift = Shift::factory()->create();
        $this->director = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => $department->id, 'position_id' => Position::factory()->level(PositionLevel::GeneralManager), 'shift_id' => $shift->id]);
        $this->director->user->assignRole(User::ROLE_DIRECTOR);
        $this->staff = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => $department->id, 'position_id' => Position::factory()->level(PositionLevel::Staff), 'shift_id' => $shift->id]);
        $this->staff->user->assignRole(User::ROLE_EMPLOYEE);

        EmployeePayrollProfile::factory()->for($this->staff)->create(['base_salary' => 6_000_000, 'fixed_allowance' => 0, 'bank_account_number' => '1234567890']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_approved_loan_is_deducted_every_payroll_until_settled(): void
    {
        $loan = $this->loans->submit($this->staff, 2_500_000, 2, 'Biaya sekolah anak', $this->staff->user);
        $this->assertSame('KSB/202611/0001', $loan->code);
        $this->assertSame(1_250_000, $loan->installment_amount);
        Notification::assertSentTo($this->director->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'menunggu persetujuan'));

        $november = $this->monthlyRun('2026-11-01');
        $line = $november->lines()->sole();
        $this->assertSame(0, $line->loan_deduction, 'Belum disetujui, belum dipotong.');
        $netBefore = $line->net_pay;

        $this->loans->approve($loan, $this->director->user);
        $line->refresh();
        $this->assertSame(1_250_000, $line->loan_deduction, 'Persetujuan langsung masuk slip draft yang sudah ada.');
        $this->assertSame($netBefore - 1_250_000, $line->net_pay);

        $this->payroll->generate($november, $this->director->user);
        $this->assertSame(1_250_000, $line->refresh()->loan_deduction, 'Menyegarkan slip tidak menggandakan cicilan.');
        $this->assertSame(1, $loan->payments()->count());

        $this->payroll->finalize($november, $this->director->user);
        $this->assertSame(1_250_000, $loan->remainingAmount());
        $this->assertSame(EmployeeLoanStatus::Active, $loan->refresh()->status);

        $december = $this->monthlyRun('2026-12-01');
        $this->assertSame(1_250_000, $december->lines()->sole()->loan_deduction);
        $this->payroll->finalize($december, $this->director->user);

        $this->assertSame(EmployeeLoanStatus::Settled, $loan->refresh()->status);
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Kasbon {$loan->code} lunas");

        $this->payroll->reopen($december, $this->director->user);
        $this->assertSame(EmployeeLoanStatus::Active, $loan->refresh()->status, 'Dibuka kembali, kasbon kembali berjalan.');

        $january = $this->monthlyRun('2027-01-01');
        $this->assertSame(0, $january->lines()->sole()->loan_deduction, 'Sisa sudah habis di slip Desember.');
    }

    public function test_last_installment_only_takes_what_is_left(): void
    {
        $loan = $this->loans->submit($this->staff, 1_000_000, 3, 'Perbaikan motor', $this->staff->user);
        $this->assertSame(334_000, $loan->installment_amount);
        $this->loans->approve($loan, $this->director->user);

        foreach (['2026-11-01', '2026-12-01'] as $month) {
            $this->payroll->finalize($this->monthlyRun($month), $this->director->user);
        }
        $january = $this->monthlyRun('2027-01-01');

        $this->assertSame(332_000, $january->lines()->sole()->loan_deduction);
    }

    public function test_rules_for_submitting_and_deciding(): void
    {
        $colleague = Employee::factory()->create(['user_id' => User::factory()]);

        $this->assertBusinessRule('karyawan sendiri atau oleh HRD', fn () => $this->loans->submit($this->staff, 1_000_000, 2, 'Keperluan', $colleague->user));
        $this->assertBusinessRule('Cicilan antara 1 sampai 24', fn () => $this->loans->submit($this->staff, 1_000_000, 30, 'Keperluan', $this->staff->user));

        $loan = $this->loans->submit($this->staff, 1_000_000, 2, 'Keperluan', $this->staff->user);
        $this->assertBusinessRule('Masih ada kasbon', fn () => $this->loans->submit($this->staff, 500_000, 1, 'Biaya kontrakan', $this->staff->user));
        $this->assertBusinessRule('oleh Direksi', fn () => $this->loans->approve($loan, $this->staff->user));

        $own = $this->loans->submit($this->director, 1_000_000, 2, 'Renovasi rumah', $this->director->user);
        $this->assertBusinessRule('kasbon Anda sendiri', fn () => $this->loans->approve($own, $this->director->user));

        $this->loans->reject($loan, $this->director->user, 'Anggaran bulan ini habis');
        $this->assertSame(EmployeeLoanStatus::Rejected, $loan->refresh()->status);
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'ditolak'));
    }

    public function test_director_cancels_an_active_loan_before_any_final_payslip(): void
    {
        $loan = $this->loans->submit($this->staff, 2_000_000, 2, 'Biaya berobat', $this->staff->user);
        $this->loans->approve($loan, $this->director->user);
        $november = $this->monthlyRun('2026-11-01');
        $this->assertSame(1_000_000, $november->lines()->sole()->loan_deduction);

        $this->assertBusinessRule('hanya dapat dibatalkan oleh Direksi', fn () => $this->loans->cancel($loan, $this->staff->user));
        $this->loans->cancel($loan, $this->director->user);

        $this->assertSame(EmployeeLoanStatus::Cancelled, $loan->refresh()->status);
        $this->assertSame(0, $november->lines()->sole()->loan_deduction);
    }

    public function test_employee_submits_from_the_web_and_only_sees_own_loans(): void
    {
        $other = EmployeeLoan::factory()->create();

        Livewire::actingAs($this->staff->user)->test(ManageEmployeeLoans::class)
            ->callAction('submit', data: ['amount' => 1_500_000, 'installments' => 3, 'reason' => 'Biaya sekolah anak'])
            ->assertHasNoActionErrors()
            ->assertCanNotSeeTableRecords([$other]);

        $loan = EmployeeLoan::query()->where('employee_id', $this->staff->id)->sole();
        $this->assertSame(500_000, $loan->installment_amount);

        Livewire::actingAs($this->director->user)->test(ManageEmployeeLoans::class)
            ->assertCanSeeTableRecords([$loan, $other])
            ->callTableAction('approve', $loan, data: ['note' => 'Ok'])
            ->assertHasNoTableActionErrors();

        $this->assertSame(EmployeeLoanStatus::Active, $loan->refresh()->status);
    }

    private function monthlyRun(string $start): PayrollRun
    {
        $start = CarbonImmutable::parse($start);

        return $this->payroll->create(PayFrequency::Monthly, $start, $start->endOfMonth(), $start->endOfMonth()->subDays(2), $this->director->user);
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
