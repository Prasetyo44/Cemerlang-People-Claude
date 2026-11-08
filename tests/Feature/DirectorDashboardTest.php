<?php

namespace Tests\Feature;

use App\Filament\Pages\DirectorDashboard;
use App\Models\PayrollLine;
use App\Models\User;
use App\Services\DirectorDashboard as DirectorDashboardReport;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DirectorDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->travelTo('2026-11-04 10:00:00');
    }

    public function test_only_directors_can_open_it_because_it_shows_salary_costs(): void
    {
        foreach (['dewi', 'it', 'joko'] as $name) {
            $this->actingAs($this->demoUser($name));
            $this->assertFalse(DirectorDashboard::canAccess(), "{$name} tidak boleh melihat Dasbor Direksi.");
            $this->get(DirectorDashboard::getUrl())->assertForbidden();
            $this->flushSession();
        }

        $this->actingAs($this->demoUser('budi'));
        $this->get(DirectorDashboard::getUrl())->assertOk()->assertSee('Karyawan aktif')->assertSee('Total biaya tenaga kerja');
    }

    public function test_summary_adds_up_payroll_attendance_and_headcount(): void
    {
        $month = CarbonImmutable::parse('2026-10-01');
        $summary = app(DirectorDashboardReport::class)->summary($month);

        $expectedGross = (int) PayrollLine::query()
            ->whereHas('payrollRun', fn ($query) => $query->whereBetween('period_end', ['2026-10-01', '2026-10-31']))
            ->sum('gross_pay');

        $this->assertGreaterThan(0, $expectedGross, 'Data demo punya penggajian Oktober.');
        $this->assertGreaterThan(0, $summary['headcount']['active']);
        $this->assertSame($expectedGross, $summary['payroll']['monthly_gross'] + $summary['payroll']['weekly_gross']);
        $this->assertSame($summary['payroll']['monthly_gross'] + $summary['payroll']['weekly_gross'] + $summary['payroll']['company_bpjs'], $summary['payroll']['total_cost']);
        $this->assertGreaterThan(0, $summary['attendance']['present'], 'Data demo punya absensi Oktober.');
        $this->assertCount(6, $summary['payroll_trend']);
        $this->assertSame($expectedGross, end($summary['payroll_trend'])['gross']);
        $this->assertSame(
            $summary['attendance']['present'],
            array_sum(array_column($summary['attendance']['departments'], 'present')),
        );

        Livewire::actingAs($this->demoUser('budi'))->test(DirectorDashboard::class)
            ->set('month', '2026-10')
            ->assertOk()
            ->assertSee('Gaji kotor 6 bulan terakhir');
    }

    private function demoUser(string $name): User
    {
        return User::query()->where('email', "{$name}@demo.cemerlang.test")->sole();
    }
}
