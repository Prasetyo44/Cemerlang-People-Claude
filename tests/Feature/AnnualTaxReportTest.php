<?php

namespace Tests\Feature;

use App\Enums\PayFrequency;
use App\Enums\PositionLevel;
use App\Enums\PtkpStatus;
use App\Filament\Pages\AnnualTax;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollLine;
use App\Models\Position;
use App\Models\User;
use App\Services\AnnualTaxReport;
use App\Services\PayrollService;
use App\Services\Pph21Calculator;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class AnnualTaxReportTest extends TestCase
{
    use RefreshDatabase;

    private Employee $director;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-28 10:00:00');
        Notification::fake();
        $this->seed(RoleSeeder::class);

        $this->director = Employee::factory()->create(['user_id' => User::factory(), 'position_id' => Position::factory()->level(PositionLevel::GeneralManager)]);
        $this->director->user->assignRole(User::ROLE_DIRECTOR);
        $this->staff = Employee::factory()->create(['join_date' => '2026-10-01', 'position_id' => Position::factory()->level(PositionLevel::Staff)]);
        EmployeePayrollProfile::factory()->for($this->staff)->create([
            'base_salary' => 15_000_000, 'fixed_allowance' => 1_000_000, 'ptkp_status' => 'TK/0', 'npwp' => '3603011234560001',
            'bpjs_health' => true, 'bpjs_employment' => true, 'bpjs_pension' => true,
        ]);
    }

    private function runOctoberToDecember(): void
    {
        $payroll = app(PayrollService::class);

        foreach (['2026-10-01', '2026-11-01', '2026-12-01'] as $month) {
            $start = CarbonImmutable::parse($month);
            $run = $payroll->create(PayFrequency::Monthly, $start, $start->endOfMonth(), $start->endOfMonth()->subDays(3), $this->director->user);
            $payroll->finalize($run, $this->director->user);
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_annual_summary_matches_the_december_year_end_calculation(): void
    {
        $this->staff->update(['join_date' => '2026-01-01']);
        $payroll = app(PayrollService::class);

        foreach (range(1, 12) as $month) {
            $start = CarbonImmutable::create(2026, $month, 1);
            $payroll->finalize($payroll->create(PayFrequency::Monthly, $start, $start->endOfMonth(), $start->endOfMonth(), $this->director->user), $this->director->user);
        }

        $lines = PayrollLine::query()->where('employee_id', $this->staff->id)->get();
        $row = app(AnnualTaxReport::class)->forYear(2026)->firstWhere('employee_id', $this->staff->id);

        $this->assertSame(1, $row['month_from']);
        $this->assertSame(12, $row['month_to']);
        $this->assertSame((int) $lines->sum('taxable_gross'), $row['line_8_gross']);
        $this->assertSame(6_000_000, $row['line_9_position_cost'], 'Biaya jabatan maksimal Rp6.000.000 setahun.');
        $this->assertSame((int) $lines->sum('pph21'), $row['line_20_withheld']);
        $this->assertGreaterThan(0, $row['line_17_tax']);
        $this->assertSame($row['line_17_tax'], $row['line_20_withheld'], 'PPh Desember menutup selisih setahun.');
        $this->assertSame('', app(AnnualTaxReport::class)->note($row));
    }

    public function test_over_withholding_for_a_new_hire_is_flagged_for_refund(): void
    {
        $this->runOctoberToDecember();

        $row = app(AnnualTaxReport::class)->forYear(2026)->firstWhere('employee_id', $this->staff->id);

        $this->assertSame(0, $row['line_17_tax'], 'Neto 3 bulan di bawah PTKP setahun.');
        $this->assertSame(1_500_000, $row['line_9_position_cost'], 'Biaya jabatan maksimal Rp500.000 x 3 bulan.');
        $this->assertSame($row['line_20_withheld'], $row['difference']);
        $this->assertStringContainsString('Lebih potong', app(AnnualTaxReport::class)->note($row));
    }

    public function test_position_cost_is_capped_per_month_worked(): void
    {
        $calculator = new Pph21Calculator;

        $this->assertSame(6_000_000, $calculator->annualBreakdown(PtkpStatus::Tk0, 300_000_000, 0)['position_cost']);
        $this->assertSame(1_000_000, $calculator->annualBreakdown(PtkpStatus::Tk0, 60_000_000, 0, 2)['position_cost']);
    }

    public function test_only_director_and_finance_open_the_page_and_print(): void
    {
        $payroll = app(PayrollService::class);
        $start = CarbonImmutable::parse('2026-11-01');
        $payroll->finalize($payroll->create(PayFrequency::Monthly, $start, $start->endOfMonth(), $start->endOfMonth(), $this->director->user), $this->director->user);
        $hrd = User::factory()->create();
        $hrd->assignRole(User::ROLE_HRD);

        $this->actingAs($hrd)->get(AnnualTax::getUrl())->assertForbidden();
        $this->actingAs($hrd)->get(route('annual-tax.print', ['year' => 2026, 'employee' => $this->staff->id]))->assertForbidden();

        $this->actingAs($this->director->user)->get(AnnualTax::getUrl())->assertOk()->assertSee($this->staff->name)->assertSee('Tahun belum lengkap');
        $this->actingAs($this->director->user)->get(route('annual-tax.print', ['year' => 2026, 'employee' => $this->staff->id]))
            ->assertOk()->assertSee('3603011234560001')->assertSee('Jumlah penghasilan bruto');

        Livewire::actingAs($this->director->user)->test(AnnualTax::class)->callAction('download')->assertFileDownloaded('1721-A1-2026.xlsx');
    }
}
