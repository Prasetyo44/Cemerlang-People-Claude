<?php

namespace Tests\Feature;

use App\Enums\PayFrequency;
use App\Enums\PositionLevel;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeBiodata;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\User;
use App\Services\BpjsReport;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BpjsReportTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private Employee $staff;

    private Employee $noCard;

    private PayrollRun $run;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->director = $this->employee()->user;
        $this->director->assignRole(User::ROLE_DIRECTOR);

        $this->staff = $this->employee(['name' => 'Ani Staf', 'nik' => 'K001']);
        EmployeePayrollProfile::factory()->withBpjs()->for($this->staff)->create(['base_salary' => 6_000_000, 'fixed_allowance' => 500_000]);
        EmployeeBiodata::factory()->for($this->staff)->create(['ktp_number' => '3603123456780001', 'bpjs_health_number' => '0001234567890', 'bpjs_employment_number' => '19012345678']);

        $this->noCard = $this->employee(['name' => 'Budi Baru', 'nik' => 'K002']);
        EmployeePayrollProfile::factory()->withBpjs()->for($this->noCard)->create(['base_salary' => 15_000_000]);

        $this->run = app(PayrollService::class)->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-28'), $this->director);
    }

    public function test_report_lists_each_contribution_per_employee_and_matches_the_payslips(): void
    {
        $sheets = app(BpjsReport::class)->sheets($this->run);

        $this->assertSame(['Ringkasan', 'BPJS Kesehatan', 'BPJS Ketenagakerjaan', 'Perlu Dicek'], array_keys($sheets));

        $ani = $sheets['BPJS Kesehatan'][1];
        $this->assertSame(['K001', 'Ani Staf', '3603123456780001', '0001234567890'], array_slice($ani, 1, 4));
        $this->assertSame([6_500_000, 260_000, 65_000, 325_000], array_slice($ani, 6, 4));

        $budi = $sheets['BPJS Kesehatan'][2];
        $this->assertSame([480_000, 120_000], array_slice($budi, 7, 2), 'Upah di atas batas Rp12 juta: iuran dihitung dari Rp12 juta.');

        $employment = $sheets['BPJS Ketenagakerjaan'][1];
        $this->assertSame('19012345678', $employment[4]);
        $this->assertSame([240_500, 130_000, 15_600, 19_500, 130_000, 65_000, 600_600], array_slice($employment, 8, 7));

        $lines = $this->run->lines()->get();
        $total = (int) $lines->sum(fn ($line): int => $line->bpjs_health_company + $line->bpjs_health_employee + $line->bpjs_jht_company + $line->bpjs_jht_employee
            + $line->bpjs_jkk_company + $line->bpjs_jkm_company + $line->bpjs_jp_company + $line->bpjs_jp_employee);
        $grandTotal = collect($sheets['Ringkasan'])->first(fn (array $row): bool => ($row[0] ?? null) === 'TOTAL SEMUA');
        $this->assertSame($total, $grandTotal[4], 'Total laporan sama dengan jumlah BPJS di slip gaji.');
        $this->assertSame('10 Desember 2026', $sheets['Ringkasan'][4][5]);
    }

    public function test_missing_card_numbers_are_listed_to_be_completed(): void
    {
        $problems = app(BpjsReport::class)->sheets($this->run)['Perlu Dicek'];

        $this->assertCount(2, $problems);
        $this->assertSame('Budi Baru', $problems[1][1]);
        $this->assertStringContainsString('No kartu BPJS Kesehatan, No KPJ BPJS Ketenagakerjaan, NIK KTP', $problems[1][2]);
    }

    public function test_director_downloads_it_from_the_payroll_page_and_hrd_cannot_open_monthly_payroll(): void
    {
        Livewire::actingAs($this->director)->test(ViewPayrollRun::class, ['record' => $this->run->getRouteKey()])
            ->callAction('bpjsReport')
            ->assertFileDownloaded('Laporan-BPJS-2026-11.xlsx');

        $hrd = $this->employee()->user;
        $hrd->assignRole(User::ROLE_HRD);

        Livewire::actingAs($hrd)->test(ViewPayrollRun::class, ['record' => $this->run->getRouteKey()])
            ->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function employee(array $attributes = []): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory()->level(PositionLevel::Staff),
            ...$attributes,
        ]);
    }
}
