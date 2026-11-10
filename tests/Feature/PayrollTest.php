<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\PositionLevel;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\PayrollSettings;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\PayrollRuns\RelationManagers\LinesRelationManager;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\PayrollExport;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private PayrollService $service;

    private Employee $presidentDirector;

    private Employee $generalManager;

    private Employee $staff;

    private Employee $dailyWorker;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(PayrollService::class);

        $this->presidentDirector = $this->employee(PositionLevel::PresidentDirector, [User::ROLE_DIRECTOR]);
        $this->generalManager = $this->employee(PositionLevel::GeneralManager, [User::ROLE_DIRECTOR]);
        $this->finance = $this->employee(PositionLevel::Staff, [User::ROLE_FINANCE])->user;
        $this->staff = $this->employee(PositionLevel::Staff);
        $this->dailyWorker = $this->employee(PositionLevel::Staff, [], ['employment_type' => EmploymentType::DailyWorker]);

        EmployeePayrollProfile::factory()->withBpjs()->for($this->staff)->create([
            'base_salary' => 6_000_000, 'fixed_allowance' => 500_000, 'overtime_hourly_rate' => 40_000, 'bank_account_number' => '1234567890',
        ]);
        EmployeePayrollProfile::factory()->for($this->dailyWorker)->create(['base_salary' => 0, 'daily_wage' => 150_000]);
        EmployeePayrollProfile::factory()->for($this->presidentDirector)->create(['base_salary' => 30_000_000]);
    }

    public function test_monthly_slip_includes_overtime_bpjs_and_ter_tax(): void
    {
        $this->approvedOvertime($this->staff, '2026-11-08', paidHours: 3, multiplier: 2, meal: 15_000);
        $this->approvedOvertime($this->staff, '2026-10-31', paidHours: 5, multiplier: 1, meal: 15_000);

        $run = $this->monthlyRun();
        $line = $run->lines()->where('employee_id', $this->staff->id)->sole();

        $this->assertSame(2, $run->lines()->count(), 'Harian Lepas tidak ikut penggajian bulanan.');
        $this->assertSame(6_000_000, $line->base_pay);
        $this->assertSame(6.0, $line->overtime_hours);
        $this->assertSame(240_000, $line->overtime_pay);
        $this->assertSame(15_000, $line->meal_allowance);
        $this->assertSame(6_755_000, $line->gross_pay);
        $this->assertSame([65_000, 130_000, 65_000], [$line->bpjs_health_employee, $line->bpjs_jht_employee, $line->bpjs_jp_employee]);
        $this->assertSame([260_000, 240_500, 130_000, 15_600, 19_500], [$line->bpjs_health_company, $line->bpjs_jht_company, $line->bpjs_jp_company, $line->bpjs_jkk_company, $line->bpjs_jkm_company]);
        $this->assertSame(7_050_100, $line->taxable_gross);
        $this->assertSame(1.25, $line->ter_rate);
        $this->assertSame(88_126, $line->pph21);
        $this->assertSame(6_406_874, $line->net_pay);
    }

    public function test_weekly_run_for_daily_workers_runs_thursday_to_wednesday(): void
    {
        $director = $this->generalManager->user;

        $this->assertBusinessRule('dimulai hari Kamis dan berakhir hari Rabu', fn () => $this->service->create(PayFrequency::Weekly, CarbonImmutable::parse('2026-11-06'), CarbonImmutable::parse('2026-11-06'), CarbonImmutable::parse('2026-11-14'), $director));

        foreach (['2026-11-05' => AttendanceStatus::Present, '2026-11-06' => AttendanceStatus::Present, '2026-11-07' => AttendanceStatus::Absent,
            '2026-11-09' => AttendanceStatus::Late, '2026-11-10' => AttendanceStatus::Present, '2026-11-11' => AttendanceStatus::Present,
            '2026-11-12' => AttendanceStatus::Present] as $date => $status) {
            Attendance::factory()->create(['employee_id' => $this->dailyWorker->id, 'work_date' => $date, 'status' => $status]);
        }

        $run = $this->service->create(PayFrequency::Weekly, CarbonImmutable::parse('2026-11-05'), CarbonImmutable::parse('2026-11-05'), CarbonImmutable::parse('2026-11-14'), $director);
        $line = $run->lines()->sole();

        $this->assertSame('2026-11-11', $run->period_end->toDateString(), 'Kamis 12 November sudah masuk minggu berikutnya.');
        $this->assertSame($this->dailyWorker->id, $line->employee_id);
        $this->assertSame(5, $line->days_worked);
        $this->assertSame(750_000, $line->base_pay);
        $this->assertSame(0, $line->pph21);
        $this->assertSame(750_000, $line->net_pay);
    }

    public function test_a_full_31_day_month_is_accepted_even_when_the_end_has_a_time(): void
    {
        $october = CarbonImmutable::parse('2026-10-01');

        $run = $this->service->create(PayFrequency::Monthly, $october, $october->endOfMonth(), $october->endOfMonth(), $this->generalManager->user);

        $this->assertSame('2026-10-31', $run->period_end->toDateString());
        $this->assertBusinessRule('paling lama 31 hari', fn () => $this->service->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-12-02'), CarbonImmutable::parse('2026-12-02'), $this->generalManager->user));
    }

    public function test_director_inputs_survive_recalculation_but_not_on_own_slip(): void
    {
        $run = $this->monthlyRun();
        $staffLine = $run->lines()->where('employee_id', $this->staff->id)->sole();
        $ownLine = $run->lines()->where('employee_id', $this->presidentDirector->id)->sole();

        $this->service->updateLine($staffLine, ['cooperative_deduction' => 100_000, 'pph21_override' => 50_000, 'extra_allowance' => 250_000, 'extra_allowance_note' => 'Insentif'], $this->generalManager->user);
        $this->service->generate($run, $this->generalManager->user);
        $staffLine->refresh();

        $this->assertSame(100_000, $staffLine->cooperative_deduction);
        $this->assertSame(50_000, $staffLine->pph21);
        $this->assertSame(250_000, $staffLine->extra_allowance);
        $this->assertSame(6_750_000 - 260_000 - 50_000 - 100_000, $staffLine->net_pay);

        $this->assertBusinessRule('slip gaji Anda sendiri', fn () => $this->service->updateLine($ownLine, ['deduction' => 0], $this->presidentDirector->user));
        $this->assertBusinessRule('hanya dapat diisi', fn () => $this->service->updateLine($staffLine, ['deduction' => 0], $this->finance));
    }

    public function test_director_confirms_even_with_own_slip_then_finance_records_payment(): void
    {
        $run = $this->monthlyRun();

        $this->assertBusinessRule('dikonfirmasi Direksi sebelum dibayar', fn () => $this->service->markPaid($run, $this->finance, CarbonImmutable::today(), 'REF1'));

        $this->assertTrue($run->lines()->where('employee_id', $this->presidentDirector->id)->exists(), 'Semua Direksi ikut digaji, jadi konfirmasi tidak boleh terkunci.');
        Notification::fake();
        $this->service->finalize($run, $this->presidentDirector->user);
        Notification::assertSentTo($this->finance, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Penggajian {$run->code} siap dibayar");
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_starts_with($notice->title, 'Slip gaji'));
        $this->assertBusinessRule('sudah dikonfirmasi', fn () => $this->service->generate($run, $this->generalManager->user));
        $this->assertBusinessRule('hanya dicatat oleh Finance', fn () => $this->service->markPaid($run, $this->generalManager->user, CarbonImmutable::today(), 'REF1'));

        $this->service->markPaid($run, $this->finance, CarbonImmutable::today(), 'KBB-778899');
        $this->assertSame(PayrollStatus::Paid, $run->refresh()->status);
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'sudah ditransfer'));

        $this->assertBusinessRule('bertabrakan', fn () => $this->monthlyRun());
    }

    public function test_december_tax_is_recalculated_for_the_whole_year(): void
    {
        $profile = $this->staff->payrollProfile;
        $profile->update(['base_salary' => 10_000_000, 'fixed_allowance' => 0, 'bpjs_health' => false, 'bpjs_employment' => false, 'bpjs_pension' => false]);

        $earlier = PayrollRun::factory()->create(['period_start' => '2026-01-01', 'period_end' => '2026-11-30', 'status' => PayrollStatus::Final]);
        PayrollLine::create([
            'payroll_run_id' => $earlier->id, 'employee_id' => $this->staff->id, 'employee_nik' => $this->staff->nik, 'employee_name' => $this->staff->name,
            'ptkp_status' => 'TK/0', 'tax_method' => 'ter', 'taxable_gross' => 110_000_000, 'pph21' => 2_000_000,
        ]);

        $december = $this->service->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'), CarbonImmutable::parse('2026-12-28'), $this->generalManager->user);
        $line = $december->lines()->where('employee_id', $this->staff->id)->sole();

        $this->assertSame(1_000_000, $line->pph21, 'PKP 60 jt → PPh setahun 3 jt, sudah dipotong 2 jt.');
        $this->assertStringContainsString('dihitung setahun', $line->calculation_note);
    }

    public function test_employee_sees_own_payslip_only_after_confirmation(): void
    {
        $run = $this->monthlyRun();
        $line = $run->lines()->where('employee_id', $this->staff->id)->sole();
        $this->staff->user->device()->create(['device_id' => 'hp-staff']);
        $api = fn () => $this->actingAs($this->staff->user, 'sanctum')->withHeader('X-Device-Id', 'hp-staff');

        $api()->getJson(route('api.v1.payslips.index'))->assertOk()->assertJsonCount(0, 'data');
        $api()->getJson(route('api.v1.payslips.show', $line))->assertForbidden();

        $this->service->finalize($run, $this->generalManager->user);

        $api()->getJson(route('api.v1.payslips.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.net_pay', $line->net_pay);
        $api()->getJson(route('api.v1.payslips.show', $run->lines()->where('employee_id', $this->presidentDirector->id)->sole()))->assertNotFound();

        $this->actingAs($this->staff->user, 'web')->get(route('payslips.print', $line))->assertOk()->assertSee('Gaji diterima');
        $this->actingAs($this->dailyWorker->user, 'web')->get(route('payslips.print', $line))->assertForbidden();
        $this->actingAs($this->finance, 'web')->get(route('payslips.print', $line))->assertOk();
    }

    public function test_bca_excel_matches_the_converter_columns_and_skips_bad_accounts(): void
    {
        Setting::put('payroll.bca_debit_account', '0987654321');
        Setting::put('payroll.bca_corporate_id', 'ICHIBAN01');
        $this->presidentDirector->payrollProfile->update(['bank_account_number' => null]);
        EmployeePayrollProfile::factory()->for($this->generalManager)->create(['base_salary' => 20_000_000, 'bank_account_number' => '12345']);
        $run = $this->monthlyRun();
        $export = app(PayrollExport::class);
        $staffLine = $run->lines()->where('employee_id', $this->staff->id)->sole();

        $zip = new ZipArchive;
        $zip->open($export->write($run));
        $sheet = fn (int $number): string => $zip->getFromName("xl/worksheets/sheet{$number}.xml");
        $cells = fn (string $xml, int $row): array => $this->rowValues($xml, $row);

        $this->assertSame(PayrollExport::MULTI_PAYROLL_HEADERS, $cells($sheet(1), 1));
        $multiPayroll = $cells($sheet(1), 2);
        $this->assertSame(['1', 'BCA', '1234567890', mb_strtoupper($staffLine->bank_account_name ?: $staffLine->employee_name), (string) $staffLine->net_pay, $staffLine->employee_nik, 'Gaji Nov 2026'], $multiPayroll);
        $this->assertSame(1, substr_count($sheet(1), '<row ') - 1, 'Hanya karyawan dengan rekening benar yang ikut transfer, tanpa baris total.');

        $this->assertSame(PayrollExport::MFTS_HEADERS, $cells($sheet(2), 1));
        $this->assertSame(['GJ202611010001', $run->pay_date->format('d/m/Y'), '0987654321', '1234567890'], array_slice($cells($sheet(2), 2), 0, 4));

        $this->assertStringContainsString('ICHIBAN01', $sheet(3));
        $this->assertStringContainsString('Rekening BCA belum diisi', $sheet(4));
        $this->assertStringContainsString('Nomor rekening bukan 10 angka', $sheet(4));
        $this->assertStringContainsString('<sheet name="Multi Payroll"', $zip->getFromName('xl/workbook.xml'));
        $this->assertSame('DRAF-gaji-GJ-20261101.xlsx', $export->fileName($run));
    }

    public function test_director_saves_klikbca_details_from_the_settings_page(): void
    {
        $this->actingAs($this->generalManager->user);

        Livewire::test(PayrollSettings::class)
            ->fillForm(['bca_debit_account' => '12AB'])
            ->call('save')
            ->assertHasFormErrors(['bca_debit_account' => 'regex']);

        Livewire::test(PayrollSettings::class)
            ->fillForm(['bca_debit_account' => '0987654321', 'bca_corporate_id' => ' ICHIBAN01 ', 'bca_company_code' => 'KD01'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('0987654321', Setting::get('payroll.bca_debit_account'));
        $this->assertSame('ICHIBAN01', Setting::get('payroll.bca_corporate_id'));
        $this->assertSame('BCA', Setting::get('payroll.bca_transfer_type'));
        $this->assertSame(4, Setting::get('payroll.bpjs_health_company_rate'));
    }

    /**
     * @return list<string>
     */
    private function rowValues(string $sheetXml, int $row): array
    {
        preg_match('/<row r="'.$row.'">(.*?)<\/row>/s', $sheetXml, $match);
        preg_match_all('/<(?:t xml:space="preserve"|v)>(.*?)<\/(?:t|v)>/s', $match[1] ?? '', $values);

        return array_map(fn (string $value): string => html_entity_decode($value, ENT_XML1), $values[1]);
    }

    public function test_payroll_pages_are_for_directors_and_finance_and_hrd_sees_only_daily_workers(): void
    {
        $this->actingAs($this->generalManager->user);
        foreach (['/penggajian', '/data-gaji', '/aturan-payroll', '/slip-gaji', '/koreksi-gaji'] as $url) {
            $this->get($url)->assertOk();
        }

        Livewire::test(ListPayrollRuns::class)
            ->callAction('createPayroll', ['frequency' => PayFrequency::Monthly->value, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'pay_date' => '2026-11-28'])
            ->assertHasNoActionErrors();
        $run = PayrollRun::sole();
        $staffLine = $run->lines()->where('employee_id', $this->staff->id)->sole();
        $this->get('/penggajian/'.$run->id)->assertOk();

        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewPayrollRun::class])
            ->assertCanSeeTableRecords($run->lines)
            ->callTableAction('editLine', $staffLine, ['base_pay' => 6_000_000, 'extra_allowance' => 0, 'deduction' => 75_000, 'deduction_note' => 'Kasbon', 'cooperative_deduction' => 0, 'pph21_override' => null])
            ->assertHasNoTableActionErrors();
        $this->assertSame(75_000, $staffLine->refresh()->deduction);

        $this->actingAs($this->finance);
        $this->get('/penggajian')->assertOk();
        $this->get('/data-gaji')->assertForbidden();

        $hrd = $this->employee(PositionLevel::Kepala, [User::ROLE_HRD])->user;
        $this->actingAs($hrd);
        $this->get('/penggajian')->assertOk()->assertDontSee($run->code);
        $this->get('/penggajian/'.$run->id)->assertNotFound();
        $this->get('/data-gaji')->assertForbidden();
        $this->get('/slip-gaji')->assertOk();
    }

    private function monthlyRun(): PayrollRun
    {
        return $this->service->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-28'), $this->generalManager->user);
    }

    private function approvedOvertime(Employee $employee, string $date, int $paidHours, float $multiplier, int $meal): void
    {
        $request = OvertimeRequest::create([
            'code' => 'SPL/'.$date, 'requester_employee_id' => $this->generalManager->id, 'department_id' => $employee->department_id,
            'work_date' => $date, 'timing' => 'setelah_shift', 'start_at' => $date.' 17:00', 'end_at' => $date.' 20:00',
            'work_description' => 'Stok opname', 'location' => 'Gudang', 'status' => RequestStatus::Approved,
        ]);
        OvertimeParticipant::create([
            'overtime_request_id' => $request->id, 'employee_id' => $employee->id, 'regular_start_at' => $date.' 08:00',
            'regular_end_at' => $date.' 17:00', 'paid_hours' => $paidHours, 'multiplier' => $multiplier, 'meal_allowance' => $meal,
        ]);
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
