<?php

namespace Tests\Feature;

use App\Enums\KpiDirection;
use App\Enums\KpiSource;
use App\Enums\VisitOutcome;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\DepartmentReport;
use App\Filament\Resources\DepartmentKpis\DepartmentKpiResource;
use App\Filament\Resources\DepartmentKpis\Pages\ManageDepartmentKpis;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\DepartmentKpi;
use App\Models\DepartmentKpiValue;
use App\Models\Employee;
use App\Models\User;
use App\Services\DepartmentKpiLibrary;
use App\Services\DepartmentPerformance;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DepartmentReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 10:00:00');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->travelTo('2026-11-20 10:00:00');
    }

    public function test_demo_follows_the_company_structure_with_example_kpis_and_six_months_of_targets_in_every_department(): void
    {
        foreach (Department::query()->where('is_active', true)->get() as $department) {
            $kpis = DepartmentKpi::query()->where('department_id', $department->id)->get();
            $this->assertNotEmpty($kpis, "{$department->name} belum punya contoh KPI.");
            $this->assertTrue($kpis->contains('source', KpiSource::OnTimeRate), "{$department->name} tidak punya KPI absensi.");
            $this->assertSame(6, DepartmentKpiValue::query()->where('department_kpi_id', $kpis->first()->id)->whereNotNull('target')->count());
        }

        $this->assertTrue(DepartmentKpi::query()->whereHas('department', fn ($query) => $query->where('name', 'Sales Retail'))->where('name', 'Omzet penjualan')->exists());
        $this->assertTrue(DepartmentKpi::query()->whereHas('department', fn ($query) => $query->where('name', 'QC Tinta'))->where('name', 'Batch lolos uji pertama')->exists());

        $kpiNames = fn (string $department): array => DepartmentKpi::query()->whereHas('department', fn ($query) => $query->where('name', $department))->pluck('name')->all();
        $this->assertContains('Rencana produksi tercapai', $kpiNames('PPIC'));
        $this->assertContains('Kecelakaan kerja', $kpiNames('HSE'));
        $this->assertContains('Formula/produk baru selesai', $kpiNames('R&D Cat'));
        $this->assertContains('Akurasi stok bahan baku', $kpiNames('Gudang Bahan Baku'));
        $this->assertContains('Temuan audit ISO ditutup', $kpiNames('Management Representative'));
        $this->assertSame('Cat', $this->department('QC Cat')->parent->name, 'Struktur mengikuti bagan SO-TGR: QC Cat di bawah divisi Cat.');
        $this->assertSame('Tinta', $this->department('R&D Ink')->parent->name);
    }

    public function test_management_sees_every_department_and_heads_see_only_their_own(): void
    {
        $service = app(DepartmentPerformance::class);
        $names = fn (string $user): array => $service->departmentsFor($this->demoUser($user))->pluck('name')->sort()->values()->all();

        $this->assertCount(Department::query()->where('is_active', true)->count(), $names('budi'));
        $this->assertCount(Department::query()->where('is_active', true)->count(), $names('sri'), 'General Manager melihat semua departemen.');
        $this->assertSame(['Produksi Ink', 'QC Tinta', 'R&D Ink', 'Teknisi Tinta', 'Tinta'], $names('andi'), 'Manager Tinta melihat Tinta dan bagian di bawahnya.');
        $this->assertSame(['QC Tinta'], $names('rina'));
        $this->assertSame([], $names('joko'));

        $this->actingAs($this->demoUser('budi'));
        $this->get(DepartmentReport::getUrl())->assertOk()->assertSee('Peringkat departemen')->assertSee('Sales Retail');
        $this->flushSession();

        $this->actingAs($this->demoUser('joko'));
        $this->get(DepartmentReport::getUrl())->assertForbidden();
        $this->flushSession();

        $this->actingAs($this->demoUser('rina'));
        $this->get(DepartmentReport::getUrl(['departemen' => $this->department('Sales Retail')->id]))
            ->assertOk()->assertSee('QC Tinta')->assertDontSee('Omzet penjualan');
    }

    public function test_head_fills_actuals_but_only_directors_set_targets(): void
    {
        $qc = $this->department('QC Tinta');
        $kpi = DepartmentKpi::query()->where('department_id', $qc->id)->where('name', 'Batch lolos uji pertama')->sole();
        $value = fn (): DepartmentKpiValue => DepartmentKpiValue::query()->where('department_kpi_id', $kpi->id)->whereDate('period', '2026-11-01')->sole();
        $targetBefore = $value()->target;

        Livewire::actingAs($this->demoUser('rina'))->test(DepartmentReport::class)
            ->assertSet('departmentId', $qc->id)
            ->set("actuals.{$kpi->id}", '97,5')
            ->set("notes.{$kpi->id}", 'Satu batch diulang karena viskositas')
            ->set("targets.{$kpi->id}", '50')
            ->call('save')
            ->assertNotified('Laporan QC Tinta disimpan');

        $this->assertSame(97.5, $value()->actual);
        $this->assertSame('Satu batch diulang karena viskositas', $value()->note);
        $this->assertSame($this->demoUser('rina')->id, $value()->actual_filled_by_user_id);
        $this->assertSame($targetBefore, $value()->target, 'Kepala tidak bisa mengubah target.');

        Livewire::actingAs($this->demoUser('budi'))->test(DepartmentReport::class, ['departmentId' => $qc->id])
            ->set("targets.{$kpi->id}", '98')
            ->call('save');

        $this->assertSame(98.0, $value()->target);

        $this->expectException(BusinessRuleException::class);
        app(DepartmentPerformance::class)->saveActuals($this->demoUser('rina'), $this->department('Sales Retail'), CarbonImmutable::parse('2026-11-01'), []);
    }

    public function test_score_is_weighted_and_lower_is_better_kpis_are_inverted(): void
    {
        $department = Department::factory()->create(['name' => 'Gudang Uji']);
        $output = DepartmentKpi::factory()->create(['department_id' => $department->id, 'name' => 'Pengiriman', 'unit' => '%', 'weight' => 1]);
        $reject = DepartmentKpi::factory()->lowerIsBetter()->create(['department_id' => $department->id, 'name' => 'Reject', 'unit' => '%', 'weight' => 3]);
        DepartmentKpiValue::query()->create(['department_kpi_id' => $output->id, 'period' => '2026-10-01', 'target' => 100, 'actual' => 90]);
        DepartmentKpiValue::query()->create(['department_kpi_id' => $reject->id, 'period' => '2026-10-01', 'target' => 5, 'actual' => 4]);

        $report = app(DepartmentPerformance::class)->report($department, CarbonImmutable::parse('2026-10-01'));

        $this->assertSame(90.0, $report['rows'][0]['achievement']);
        $this->assertSame(DepartmentPerformance::STATUS_NEAR, $report['rows'][0]['status']);
        $this->assertSame(125.0, $report['rows'][1]['achievement']);
        $this->assertSame(112.5, $report['score'], '(90×1 + 120×3) ÷ 4: pencapaian di atas 120% dibatasi.');
        $this->assertSame(DepartmentPerformance::STATUS_BELOW, DepartmentPerformance::statusFor(79.9));
        $this->assertSame(1250000.0, DepartmentPerformance::parseNumber('Rp 1.250.000'));
        $this->assertSame(97.5, DepartmentPerformance::parseNumber('97,5'));
        $this->assertNull(DepartmentPerformance::parseNumber('banyak'));
        $this->assertNull(DepartmentPerformance::achievement(KpiDirection::Higher, null, 10));
    }

    public function test_automatic_kpi_counts_visits_with_orders_from_the_department(): void
    {
        $department = Department::factory()->create(['name' => 'Sales Cabang Bekasi']);
        $sales = Employee::factory()->create(['department_id' => $department->id]);
        CustomerVisit::factory()->create(['employee_id' => $sales->id, 'outcome' => VisitOutcome::Ordered, 'captured_at' => '2026-10-05 10:00:00']);
        CustomerVisit::factory()->create(['employee_id' => $sales->id, 'outcome' => VisitOutcome::Done, 'captured_at' => '2026-10-06 10:00:00']);
        CustomerVisit::factory()->create(['employee_id' => $sales->id, 'outcome' => VisitOutcome::Ordered, 'captured_at' => '2026-09-30 10:00:00']);
        $orders = DepartmentKpi::factory()->automatic(KpiSource::CustomerOrders)->create(['department_id' => $department->id, 'name' => 'Order']);
        DepartmentKpiValue::query()->create(['department_kpi_id' => $orders->id, 'period' => '2026-10-01', 'target' => 2]);

        $row = app(DepartmentPerformance::class)->report($department, CarbonImmutable::parse('2026-10-01'))['rows'][0];

        $this->assertSame(1.0, $row['actual']);
        $this->assertSame(50.0, $row['achievement']);
        $this->assertTrue($row['automatic']);

        $empty = Department::factory()->create(['name' => 'Departemen Baru']);
        DepartmentKpi::factory()->automatic(KpiSource::AbsentDays)->create(['department_id' => $empty->id, 'name' => 'Hari alpa']);
        $this->assertNull(app(DepartmentPerformance::class)->report($empty, CarbonImmutable::parse('2026-10-01'))['rows'][0]['actual'], 'Tanpa absensi, 0 alpa bukan prestasi.');
    }

    public function test_examples_follow_the_department_name_and_are_not_installed_twice(): void
    {
        $library = app(DepartmentKpiLibrary::class);
        $this->assertSame('qc', $library->typeFor($this->department('QC Tinta')));
        $this->assertSame('teknisi', $library->typeFor($this->department('Teknisi Cat')));
        $this->assertSame('produksi', $library->typeFor($this->department('Tinta')));

        $warehouse = Department::factory()->create(['name' => 'Gudang Ekspedisi']);
        $it = User::query()->where('email', 'it@demo.cemerlang.test')->sole();

        Livewire::actingAs($it)->test(ManageDepartmentKpis::class)
            ->callAction('applyExamples', data: ['departments' => [$warehouse->id]])
            ->assertNotified();

        $names = DepartmentKpi::query()->where('department_id', $warehouse->id)->pluck('name')->all();
        $this->assertContains('Pengiriman tepat waktu', $names);
        $this->assertContains('Karyawan hadir tepat waktu', $names);
        $this->assertSame(0, $library->apply($warehouse));

        $this->actingAs($this->demoUser('dewi'));
        $this->get(DepartmentKpiResource::getUrl())->assertForbidden();
    }

    private function department(string $name): Department
    {
        return Department::query()->where('name', $name)->sole();
    }

    private function demoUser(string $name): User
    {
        return User::query()->where('email', "{$name}@demo.cemerlang.test")->sole();
    }
}
