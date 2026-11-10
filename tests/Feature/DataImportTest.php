<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Enums\PtkpStatus;
use App\Filament\Pages\ImportData;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\Position;
use App\Models\User;
use App\Services\DataImport;
use App\Services\XlsxReader;
use App\Services\XlsxWriter;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-06 09:00:00');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
    }

    public function test_it_team_imports_new_employees_with_a_supervisor_from_the_same_file(): void
    {
        $branch = Branch::query()->orderBy('id')->first();
        $department = Department::query()->orderBy('id')->first();
        $position = Position::query()->orderBy('id')->first();

        $file = $this->excel([
            ['NIK', 'Nama', 'Cabang', 'Departemen', 'Jabatan', 'NIK atasan', 'Status kerja', 'Tanggal masuk', 'No HP'],
            ['IMP002', 'Budi Bawahan', mb_strtoupper($branch->name), $department->name, $position->name, 'imp001', 'Kontrak', '15/01/2025', '081200000002'],
            ['IMP001', 'Ani Atasan', $branch->code, $department->name, $position->name, '', 'Tetap', '2024-01-02', '081200000001'],
        ]);

        Livewire::actingAs($this->itTeam())->test(ImportData::class)
            ->set('data.type', DataImport::EMPLOYEES)
            ->set('data.file', $file)
            ->call('check')
            ->assertSee('Semua baris benar')
            ->assertSee('Budi Bawahan')
            ->call('import')
            ->assertNotified('Data tersimpan');

        $budi = Employee::query()->where('nik', 'IMP002')->sole();
        $this->assertSame('Ani Atasan', $budi->supervisor->name);
        $this->assertSame(EmploymentType::Contract, $budi->employment_type);
        $this->assertSame('2025-01-15', $budi->join_date->toDateString());
        $this->assertSame('IMP002', $budi->machine_pin, 'PIN mesin kosong = sama dengan NIK.');
        $this->assertSame('081200000002', $budi->phone);
        $this->assertSame($branch->id, Employee::query()->where('nik', 'IMP001')->sole()->branch_id, 'Cabang boleh ditulis dengan kodenya.');
    }

    public function test_existing_employee_is_updated_and_empty_cells_keep_old_values(): void
    {
        $joko = Employee::query()->where('nik', 'DEMO005')->sole();
        $oldDepartment = $joko->department_id;

        $result = $this->check(DataImport::EMPLOYEES, [
            ['NIK', 'Nama', 'Departemen', 'No HP'],
            ['DEMO005', '', '', '089999999999'],
        ]);

        $this->assertSame('ubah', $result['rows'][0]['action']);
        $this->assertSame([], $result['rows'][0]['errors']);

        app(DataImport::class)->import(DataImport::EMPLOYEES, $result['rows'], $this->itTeam());

        $joko->refresh();
        $this->assertSame('Joko Susilo', $joko->name);
        $this->assertSame($oldDepartment, $joko->department_id);
        $this->assertSame('089999999999', $joko->phone);
    }

    public function test_wrong_rows_are_shown_and_nothing_is_saved(): void
    {
        $file = $this->excel([
            ['NIK', 'Nama', 'Cabang', 'Departemen', 'Jabatan', 'Status kerja', 'Tanggal masuk', 'Email'],
            ['IMP010', 'Benar Sekali', Branch::query()->value('name'), Department::query()->value('name'), Position::query()->value('name'), 'Tetap', '2024-01-02', ''],
            ['IMP011', 'Salah Cabang', 'Cabang Mars', Department::query()->value('name'), Position::query()->value('name'), 'Freelance', '31/02/2024', 'bukan-email'],
            ['IMP010', 'Dobel', '', '', '', '', '', ''],
        ]);

        Livewire::actingAs($this->itTeam())->test(ImportData::class)
            ->set('data.type', DataImport::EMPLOYEES)
            ->set('data.file', $file)
            ->call('check')
            ->assertSee('Cabang "Cabang Mars" tidak ada di menu Cabang & Lokasi.')
            ->assertSee('Status kerja harus Tetap, Kontrak, atau Harian Lepas.')
            ->assertSee('Tanggal masuk "31/02/2024" bukan tanggal yang benar.')
            ->assertSee('Email "bukan-email" tidak valid.')
            ->assertSee('NIK IMP010 muncul lebih dari sekali di file.')
            ->assertDontSee('PIN mesin IMP010')
            ->assertDontSee('Simpan data')
            ->call('import');

        $this->assertFalse(Employee::query()->whereIn('nik', ['IMP010', 'IMP011'])->exists());
    }

    public function test_only_the_director_imports_salary_and_bank_data(): void
    {
        $this->assertArrayNotHasKey(DataImport::PAYROLL, DataImport::typesFor($this->itTeam()));
        $this->assertSame([DataImport::PAYROLL], array_keys(DataImport::typesFor($this->user('DEMO002'))));

        $rows = [
            ['NIK', 'Gaji pokok', 'Status PTKP', 'BPJS Kesehatan', 'No rekening', 'Nama rekening'],
            ['DEMO005', 'Rp 6.250.000', 'k/1', 'Tidak', '0123456789', 'Joko Susilo'],
        ];

        $this->assertSame(['Anda tidak berhak mengimpor data ini.'], $this->check(DataImport::PAYROLL, $rows, $this->itTeam())['errors']);

        Livewire::actingAs($this->user('DEMO002'))->test(ImportData::class)
            ->assertSet('data.type', DataImport::PAYROLL)
            ->set('data.file', $this->excel($rows))
            ->call('check')
            ->call('import')
            ->assertNotified('Data tersimpan');

        $profile = Employee::query()->where('nik', 'DEMO005')->sole()->payrollProfile;
        $this->assertSame(6_250_000, $profile->base_salary);
        $this->assertSame(PtkpStatus::K1, $profile->ptkp_status);
        $this->assertFalse($profile->bpjs_health);
        $this->assertSame('0123456789', $profile->bank_account_number);

        $own = $this->check(DataImport::PAYROLL, [['NIK', 'Gaji pokok'], ['DEMO002', '1']], $this->user('DEMO002'));
        $this->assertStringContainsString('Data gaji Anda sendiri', $own['rows'][0]['errors'][0]);
    }

    public function test_leave_balances_are_imported_per_year(): void
    {
        $joko = Employee::query()->where('nik', 'DEMO005')->sole();

        $result = $this->check(DataImport::LEAVE_BALANCES, [
            ['NIK', 'Tahun', 'Jatah', 'Sisa tahun lalu', 'Sudah dipakai'],
            ['DEMO005', '2027', '12', '2', '1,5'],
            ['TIDAKADA', '2027', '12', '', ''],
        ]);

        $this->assertSame('NIK TIDAKADA belum ada di Data Karyawan. Impor data karyawan dulu.', $result['rows'][1]['errors'][0]);

        $result['rows'] = [$result['rows'][0]];
        app(DataImport::class)->import(DataImport::LEAVE_BALANCES, $result['rows'], $this->itTeam());

        $balance = LeaveBalance::query()->where('employee_id', $joko->id)->where('year', 2027)->sole();
        $this->assertSame(12.5, $balance->remainingDays());
    }

    public function test_template_can_be_downloaded_and_read_back(): void
    {
        $path = app(DataImport::class)->template(DataImport::EMPLOYEES);
        $rows = app(XlsxReader::class)->rows($path);

        $this->assertSame(array_keys(DataImport::COLUMNS[DataImport::EMPLOYEES]), $rows[0]);
        $this->assertSame([], $this->check(DataImport::EMPLOYEES, $rows)['rows'][0]['errors'], 'Baris contoh di file contoh langsung lolos pemeriksaan.');

        Livewire::actingAs($this->itTeam())->test(ImportData::class)
            ->callAction('template')
            ->assertFileDownloaded('Contoh-Impor-karyawan.xlsx');
    }

    public function test_csv_with_semicolons_is_accepted(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "NIK;Tahun;Jatah\nDEMO005;2028;12\n");

        $rows = app(XlsxReader::class)->rows($path, 'saldo.csv');

        $this->assertSame([['NIK', 'Tahun', 'Jatah'], ['DEMO005', '2028', '12']], $rows);
    }

    public function test_page_is_hidden_from_hrd_and_employees(): void
    {
        $this->actingAs($this->user('DEMO006'))->get(ImportData::getUrl())->assertForbidden();
        $employee = User::factory()->create();
        $employee->assignRole(User::ROLE_EMPLOYEE);
        $this->flushSession();
        $this->actingAs($employee)->get(ImportData::getUrl())->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->itTeam())->get(ImportData::getUrl())->assertOk()->assertSee('Impor Data dari Excel');
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array{errors: list<string>, rows: list<array<string, mixed>>}
     */
    private function check(string $type, array $rows, ?User $actor = null): array
    {
        return app(DataImport::class)->check($type, $rows, $actor ?? $this->itTeam());
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function excel(array $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('data.xlsx', (string) file_get_contents(app(XlsxWriter::class)->write(['Data' => $rows])));
    }

    private function itTeam(): User
    {
        $user = User::factory()->create();
        $user->assignRole(User::ROLE_SUPER_ADMIN);

        return $user;
    }

    private function user(string $nik): User
    {
        return Employee::query()->where('nik', $nik)->sole()->user;
    }
}
