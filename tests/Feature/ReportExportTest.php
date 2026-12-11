<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Models\Department;
use App\Models\User;
use App\Services\ReportExport;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private ReportExport $export;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->travelTo('2026-11-04 10:00:00');
        $this->export = app(ReportExport::class);
    }

    public function test_attendance_recap_has_a_code_per_day_and_totals(): void
    {
        $sheets = $this->export->sheets(ReportExport::ATTENDANCE, $this->date('2026-10-26'), $this->date('2026-11-01'));

        $this->assertSame(['Rekap', 'Detail', 'Keterangan'], array_keys($sheets));
        $header = $sheets['Rekap'][0];
        $this->assertSame(['NIK', 'Nama', 'Departemen', '26', '27', '28', '29', '30', '31', '1'], array_slice($header, 0, 10));
        $this->assertSame('Total terlambat (menit)', end($header));

        $joko = collect($sheets['Rekap'])->firstWhere(1, 'Joko Susilo');
        $this->assertSame('L', $joko[8], 'Sabtu 31 Oktober libur untuk shift Senin-Jumat.');
        $this->assertContains($joko[3], ['H', 'T', 'C', 'I', 'S', 'A']);
        $this->assertGreaterThan(1, count($sheets['Detail']));

        $beforeDemoData = $this->export->sheets(ReportExport::ATTENDANCE, $this->date('2026-10-01'), $this->date('2026-10-02'));
        $this->assertSame(['A', 'A'], array_slice(collect($beforeDemoData['Rekap'])->firstWhere(1, 'Joko Susilo'), 3, 2), 'Hari kerja tanpa data dihitung alpa.');
    }

    public function test_department_filter_limits_the_rows(): void
    {
        $hrd = Department::query()->where('code', 'HRD')->value('id');

        $sheets = $this->export->sheets(ReportExport::LEAVE, $this->date('2026-10-01'), $this->date('2026-11-30'), $hrd);

        $names = array_column(array_slice($sheets['Saldo Cuti 2026'], 1), 1);
        $this->assertEqualsCanonicalizing(['Dewi Lestari', 'Fajar Nugroho'], $names);
        $this->assertSame(['Pengajuan', 'Saldo Cuti 2026'], array_keys($sheets));
    }

    public function test_overtime_and_reimbursement_reports_list_the_demo_data(): void
    {
        $overtime = $this->export->sheets(ReportExport::OVERTIME, $this->date('2026-10-01'), $this->date('2026-11-30'));
        $reimbursement = $this->export->sheets(ReportExport::REIMBURSEMENT, $this->date('2026-10-01'), $this->date('2026-11-30'));

        $this->assertSame(['Per Karyawan', 'Detail'], array_keys($overtime));
        $this->assertCount(7, $overtime['Detail'], 'Enam contoh lembur yang disetujui (biasa, Minggu, HL, cuci jerigen, spray, SPL mendadak); SPL yang masih menunggu dan peserta tambahan yang belum disetujui belum masuk laporan.');
        $this->assertSame('Agus Salim', $reimbursement['Reimbursement'][1][3]);
        $this->assertSame(155000, $reimbursement['Reimbursement'][1][6]);
        $this->assertCount(5, $reimbursement['Rincian Nota'], 'Bensin + parkir Agus, tol + parkir Bayu (sudah dicairkan).');
    }

    public function test_written_file_is_a_valid_workbook(): void
    {
        $path = $this->export->write(ReportExport::ATTENDANCE, $this->date('2026-10-01'), $this->date('2026-10-31'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('<cols>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        unlink($path);
    }

    public function test_hrd_downloads_and_finance_only_sees_payment_reports(): void
    {
        $this->actingAs($this->demoUser('dewi'));

        Livewire::test(Reports::class)
            ->fillForm(['report' => ReportExport::ATTENDANCE, 'start' => '2026-10-01', 'end' => '2026-10-31'])
            ->call('download')
            ->assertFileDownloaded('Laporan-Kehadiran-20261001_20261031.xlsx');

        $this->actingAs($this->demoUser('maya'));
        $this->assertSame([ReportExport::OVERTIME, ReportExport::REIMBURSEMENT], array_keys(Reports::allowedReports()));
        $this->get(Reports::getUrl())->assertOk();

        $this->actingAs($this->demoUser('joko'));
        $this->assertFalse(Reports::canAccess());
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    private function demoUser(string $name): User
    {
        return User::query()->where('email', "{$name}@demo.cemerlang.test")->sole();
    }
}
