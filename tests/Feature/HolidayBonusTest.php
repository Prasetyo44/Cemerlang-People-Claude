<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Services\AnnualTaxReport;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HolidayBonusTest extends TestCase
{
    use RefreshDatabase;

    private PayrollService $service;

    private User $director;

    private Employee $senior;

    private Employee $newcomer;

    private Employee $justJoined;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(PayrollService::class);
        $this->director = $this->employee([User::ROLE_DIRECTOR], ['join_date' => '2020-01-01'])->user;

        $this->senior = $this->employee([], ['join_date' => '2024-03-01']);
        $this->newcomer = $this->employee([], ['join_date' => '2026-06-20']);
        $this->justJoined = $this->employee([], ['join_date' => '2026-11-30']);

        foreach ([$this->senior, $this->newcomer, $this->justJoined] as $employee) {
            EmployeePayrollProfile::factory()->for($employee)->create(['base_salary' => 6_000_000, 'fixed_allowance' => 600_000, 'bank_account_number' => '1234567890']);
        }
    }

    public function test_thr_follows_length_of_service_and_is_added_to_the_slip(): void
    {
        $run = $this->monthlyRun();
        $warning = $this->service->setHoliday($run, 'Natal', CarbonImmutable::parse('2026-12-25'), $this->director);

        $this->assertNull($warning, 'Dibayar 28 November, lebih dari 7 hari sebelum Natal.');

        $senior = $this->line($run, $this->senior);
        $this->assertSame(6_600_000, $senior->holiday_bonus, 'Masa kerja lebih dari 1 tahun: gaji pokok + tunjangan tetap.');
        $this->assertSame(6_000_000 + 600_000 + 6_600_000, $senior->gross_pay);
        $this->assertSame($senior->gross_pay, $senior->taxable_gross, 'THR ikut dihitung PPh 21 bulan ini.');

        $newcomer = $this->line($run, $this->newcomer);
        $this->assertSame(3_300_000, $newcomer->holiday_bonus, '20 Juni – 25 Desember = 6 bulan penuh, jadi 6/12.');
        $this->assertStringContainsString('THR proporsional 6/12 bulan', $newcomer->calculation_note);

        $justJoined = $this->line($run, $this->justJoined);
        $this->assertSame(0, $justJoined->holiday_bonus);
        $this->assertStringContainsString('masa kerja kurang dari 1 bulan', $justJoined->calculation_note);
    }

    public function test_setting_can_leave_out_the_fixed_allowance(): void
    {
        Setting::put('thr.include_fixed_allowance', false);

        $run = $this->monthlyRun();
        $this->service->setHoliday($run, 'Idul Fitri', CarbonImmutable::parse('2026-12-25'), $this->director);

        $this->assertSame(6_000_000, $this->line($run, $this->senior)->holiday_bonus);
    }

    public function test_director_override_survives_recalculation_and_cancelling_removes_thr(): void
    {
        $run = $this->monthlyRun();
        $this->service->setHoliday($run, 'Natal', CarbonImmutable::parse('2026-12-25'), $this->director);

        $this->service->updateLine($this->line($run, $this->senior), ['holiday_bonus_override' => 0], $this->director);
        $this->service->generate($run, $this->director);

        $senior = $this->line($run, $this->senior);
        $this->assertSame(0, $senior->holiday_bonus, 'Isi 0 = karyawan ini tidak menerima THR di periode ini.');
        $this->assertStringContainsString('THR diisi manual Direksi (hitungan sistem Rp6.600.000)', $senior->calculation_note);

        $this->service->setHoliday($run, null, null, $this->director);

        $this->assertSame(0, (int) $run->lines()->sum('holiday_bonus'));
        $this->assertNull($this->line($run, $this->senior)->holiday_bonus_override);
        $this->assertNull($run->refresh()->holiday_name);
    }

    public function test_late_pay_date_warns_and_far_holiday_is_refused(): void
    {
        $run = $this->service->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-30'), $this->director);

        $warning = $this->service->setHoliday($run, 'Waisak', CarbonImmutable::parse('2026-12-03'), $this->director);
        $this->assertStringContainsString('THR wajib dibayar paling lambat 7 hari sebelum hari raya', $warning);

        try {
            $this->service->setHoliday($run, 'Idul Fitri', CarbonImmutable::parse('2027-03-20'), $this->director);
            $this->fail('Hari raya lebih dari 3 bulan setelah periode harus ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('paling lama 3 bulan', $exception->getMessage());
        }
    }

    public function test_daily_worker_thr_is_last_twelve_months_wages_divided_by_twelve(): void
    {
        $worker = $this->employee([], ['employment_type' => EmploymentType::DailyWorker, 'join_date' => '2025-06-01']);
        EmployeePayrollProfile::factory()->for($worker)->create(['base_salary' => 0, 'daily_wage' => 150_000]);

        foreach (['2026-10-28' => 900_000, '2026-11-04' => 600_000, '2025-11-05' => 999_000] as $periodEnd => $pay) {
            $past = PayrollRun::factory()->create([
                'code' => 'GJH/'.$periodEnd, 'frequency' => PayFrequency::Weekly, 'status' => PayrollStatus::Paid,
                'period_start' => CarbonImmutable::parse($periodEnd)->subDays(6), 'period_end' => $periodEnd, 'pay_date' => $periodEnd,
            ]);
            PayrollLine::create(['payroll_run_id' => $past->id, 'employee_id' => $worker->id, 'employee_nik' => $worker->nik, 'employee_name' => $worker->name, 'base_pay' => $pay, 'gross_pay' => $pay, 'net_pay' => $pay, 'ptkp_status' => 'TK/0', 'tax_method' => 'ter']);
        }

        $run = $this->service->create(PayFrequency::Weekly, CarbonImmutable::parse('2026-11-12'), CarbonImmutable::parse('2026-11-12'), CarbonImmutable::parse('2026-11-21'), $this->director);
        $this->service->setHoliday($run, 'Natal', CarbonImmutable::parse('2026-12-25'), $this->director);

        $line = $this->line($run, $worker);
        $this->assertSame(125_000, $line->holiday_bonus, '(Rp900.000 + Rp600.000) ÷ 12; upah lebih dari setahun lalu tidak dihitung.');
        $this->assertSame(0, $line->pph21, 'THR tidak membuat upah harian terlihat naik.');
    }

    public function test_director_adds_thr_from_the_payroll_page_and_it_shows_on_slip_and_tax_report(): void
    {
        $run = $this->monthlyRun();

        Livewire::actingAs($this->director)->test(ViewPayrollRun::class, ['record' => $run->getRouteKey()])
            ->callAction('holidayBonus', ['holiday_name' => 'Natal', 'holiday_date' => '2026-12-25'])
            ->assertHasNoActionErrors()
            ->assertNotified('THR Natal dihitung: total Rp9.900.000.');

        $line = $this->line($run, $this->senior);
        $this->service->finalize($run->refresh(), $this->director);

        $this->actingAs($this->director)->get(route('payslips.print', $line))
            ->assertOk()
            ->assertSee('THR Natal')
            ->assertSee('6.600.000');

        $row = app(AnnualTaxReport::class)->forYear(2026)->firstWhere('employee_id', $this->senior->id);
        $this->assertSame(6_600_000, $row['line_7_bonus']);
        $this->assertSame($row['line_1_salary'] + $row['line_3_allowances'] + $row['line_5_insurance'] + 6_600_000, $row['line_8_gross']);
    }

    private function monthlyRun(): PayrollRun
    {
        return $this->service->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-28'), $this->director);
    }

    private function line(PayrollRun $run, Employee $employee): PayrollLine
    {
        return $run->lines()->where('employee_id', $employee->id)->sole();
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $attributes
     */
    private function employee(array $roles = [], array $attributes = []): Employee
    {
        $employee = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory()->level(PositionLevel::Staff),
            ...$attributes,
        ]);

        foreach ($roles as $role) {
            $employee->user->assignRole($role);
        }

        return $employee;
    }
}
