<?php

namespace Tests\Feature;

use App\Filament\Pages\OvertimeRecap;
use App\Models\Employee;
use App\Models\User;
use App\Services\OvertimeCostReport;
use App\Services\ReportExport;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\TestCase;

class OvertimeRecapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-30 21:50:00');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    public function test_recap_shows_overtime_cost_per_spl_and_in_total(): void
    {
        $september = $this->costs('2026-09');
        $joko = $september->filter(fn (array $row): bool => $row['nik'] === 'DEMO005');

        $this->assertSame([105_000, 280_000], $joko->pluck('pay')->sort()->values()->all(), 'Hari kerja 3 jam × Rp35.000; Minggu 4 jam × 2 × Rp35.000.');
        $this->assertSame(415_000, $joko->sum('total'), 'Upah lembur Rp385.000 + uang makan Rp30.000, sama dengan slip gaji.');

        $october = $this->costs('2026-10');
        $this->assertSame(120_000, $october->firstWhere('nik', 'DEMO019')['pay'], 'Cuci jerigen 120 × Rp1.000.');
        $this->assertSame(150_000, $october->firstWhere('nik', 'DEMO018')['pay'], 'Spray 6 jam × Rp25.000.');

        Livewire::actingAs($this->user('DEMO006'))->test(OvertimeRecap::class)
            ->filterTable('month', '2026-09')
            ->assertSee('Upah lembur')
            ->assertSee('Total biaya')
            ->assertSee('Lembur Biasa')
            ->assertSee('total biaya lembur Rp415.000');
    }

    public function test_recap_can_be_downloaded_as_excel_with_costs(): void
    {
        $sheets = app(ReportExport::class)->sheets(ReportExport::OVERTIME, CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'));

        $this->assertSame(['NIK', 'Nama', 'Departemen', 'Jumlah SPL', 'Total menit', 'Total jam dibayar', 'Total upah lembur', 'Total uang makan', 'Total biaya lembur'], $sheets['Per Karyawan'][0]);
        $this->assertSame(['DEMO005', 'Joko Susilo'], array_slice($sheets['Per Karyawan'][1], 0, 2));
        $this->assertSame([385_000, 30_000, 415_000], array_slice($sheets['Per Karyawan'][1], 6, 3));
        $this->assertSame('TOTAL', end($sheets['Per Karyawan'])[1]);
        $this->assertContains('Upah lembur', $sheets['Detail'][0]);

        Livewire::actingAs($this->user('DEMO006'))->test(OvertimeRecap::class)
            ->filterTable('month', '2026-09')
            ->callAction('downloadExcel')
            ->assertFileDownloaded('Laporan-Lembur-20260901_20260930.xlsx');
    }

    public function test_recap_prints_as_a_page_that_can_be_saved_as_pdf(): void
    {
        $this->actingAs($this->user('DEMO002'))
            ->get(route('overtime-recap.print', ['bulan' => '2026-09']))
            ->assertOk()
            ->assertSee('Rekap Lembur &amp; Biaya Lembur', false)
            ->assertSee('Cetak / simpan PDF')
            ->assertSee('Joko Susilo')
            ->assertSee('Rp415.000');

        $this->actingAs($this->user('DEMO005'))
            ->get(route('overtime-recap.print', ['bulan' => '2026-09']))
            ->assertForbidden();
    }

    /**
     * @return Collection<int, array{nik: string, pay: int, total: int}>
     */
    private function costs(string $month): Collection
    {
        $report = app(OvertimeCostReport::class);
        $start = CarbonImmutable::parse($month.'-01');

        return $report->participants($start, $start->endOfMonth())->map(fn ($participant): array => ['nik' => $participant->employee->nik, ...$report->costFor($participant)]);
    }

    private function user(string $nik): User
    {
        return Employee::query()->where('nik', $nik)->sole()->user;
    }
}
