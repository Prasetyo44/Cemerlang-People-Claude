<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use App\Filament\Resources\TechnicianReports\Pages\CreateTechnicianReport;
use App\Filament\Resources\TechnicianReports\Pages\EditTechnicianReport;
use App\Filament\Resources\TechnicianReports\TechnicianReportResource;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Setting;
use App\Models\TechnicianReport;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TechnicianReportTest extends TestCase
{
    use RefreshDatabase;

    private Employee $head;

    private Employee $paintTechnician;

    private Employee $inkTechnician;

    private Employee $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $paint = Department::factory()->create(['name' => 'Teknisi Cat']);
        $ink = Department::factory()->create(['name' => 'Teknisi Tinta']);
        $this->head = $this->employee(PositionLevel::Kepala, $paint);
        $this->paintTechnician = $this->employee(PositionLevel::Staff, $paint, $this->head);
        $this->inkTechnician = $this->employee(PositionLevel::Staff, $ink);
        $this->outsider = $this->employee(PositionLevel::Staff, Department::factory()->create(['name' => 'Gudang']));
    }

    public function test_app_gets_both_forms_with_a_suggested_form_and_menu_flag(): void
    {
        $this->asPhone($this->inkTechnician)->getJson(route('api.v1.technician-reports.options'))
            ->assertOk()
            ->assertJsonPath('default_form', TechnicianReportForm::Ink->value)
            ->assertJsonPath('forms.0.document_no', 'FR-CAT-TS-01')
            ->assertJsonCount(5, 'forms.0.purposes')
            ->assertJsonPath('forms.1.document_no', 'FR-INK-TS-03')
            ->assertJsonPath('forms.1.purposes.2.label', 'HANDLE COMPLAIN')
            ->assertJsonCount(9, 'ink_unit_columns');

        $this->asPhone($this->inkTechnician)->getJson(route('api.v1.me'))->assertJsonPath('data.can_use_technician_reports', true);
        $this->asPhone($this->outsider)->getJson(route('api.v1.me'))->assertJsonPath('data.can_use_technician_reports', false);
    }

    public function test_paint_technician_files_a_report_with_signature_and_photo_from_the_phone(): void
    {
        $response = $this->asPhone($this->paintTechnician)->post(route('api.v1.technician-reports.store'), [
            'form' => 'cat',
            'visit_date' => '2026-11-03',
            'customer_name' => 'PT Sinar Lantai',
            'contact_person' => 'Bu Rina',
            'address' => 'Jl. Industri 5, Cikupa',
            'phone' => '0812345678',
            'sales_name' => 'Andi',
            'topic' => 'Trial epoxy lantai gudang',
            'purposes' => ['trial', 'survey'],
            'details' => ['sj_no' => 'SJ-0091', 'visco_base' => '95 KU', 'mc_floor' => '4%', 'not_on_form' => 'x'],
            'report' => "Aplikasi lapis pertama 200 m2.\nPermukaan rata.",
            'conclusion' => 'Hasil sesuai standar.',
            'customer_signer_name' => 'Rina',
            'customer_signature' => UploadedFile::fake()->image('ttd.png'),
            'photos' => [UploadedFile::fake()->image('hasil.jpg')],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.form', 'cat')
            ->assertJsonPath('data.purposes_label', 'Trial, Survey')
            ->assertJsonPath('data.details.visco_base', '95 KU')
            ->assertJsonPath('data.has_customer_signature', true)
            ->assertJsonCount(1, 'data.photos');

        $report = TechnicianReport::sole();
        $this->assertSame($this->paintTechnician->id, $report->employee_id);
        $this->assertArrayNotHasKey('not_on_form', $report->details);
        Storage::disk('local')->assertExists($report->customer_signature_path);

        $this->get($response->json('data.share_url'))
            ->assertOk()
            ->assertSee('LAPORAN KUNJUNGAN TEKNISI')
            ->assertSee('FR-CAT-TS-01')
            ->assertSee('PT Sinar Lantai')
            ->assertSee('SJ-0091')
            ->assertSee('Selasa, 03-11-2026')
            ->assertSee('data:image/png;base64', false)
            ->assertSee('Lampiran foto');
    }

    public function test_ink_report_keeps_only_ink_purposes_and_up_to_nine_unit_rows(): void
    {
        $payload = [
            'form' => 'tinta',
            'visit_date' => '2026-11-04',
            'customer_name' => 'PT Kemasan Prima',
            'purposes' => ['trial', 'komplain'],
            'details' => [
                'machine' => 'Rotogravure 8 warna',
                'speed' => '180 m/menit',
                'lot_medium' => 'LM-77',
                'units' => [
                    ['unit' => 'Putih', 'temp' => '28', 'viscosity' => '16"', 'batch_number' => 'B-1'],
                    ['unit' => '', 'temp' => ''],
                    ['unit' => 'Merah', 'pressure_doctor_blade' => '2 bar'],
                ],
            ],
            'report' => 'Trial berjalan lancar.',
            'conclusion' => 'tidak ada di formulir tinta',
        ];

        $this->asPhone($this->inkTechnician)->postJson(route('api.v1.technician-reports.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.purposes_label', 'TRIAL, HANDLE COMPLAIN')
            ->assertJsonCount(2, 'data.details.units')
            ->assertJsonPath('data.conclusion', null);

        $this->asPhone($this->inkTechnician)->postJson(route('api.v1.technician-reports.store'), [...$payload, 'purposes' => ['survey']])
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'tidak ada di formulir Teknisi Tinta'));

        $this->asPhone($this->inkTechnician)->postJson(route('api.v1.technician-reports.store'), [...$payload, 'details' => ['units' => array_fill(0, 10, ['unit' => 'x'])]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('details.units');

        $report = TechnicianReport::sole();
        $this->actingAs($this->inkTechnician->user, 'web');
        $this->get(route('technician-reports.print', $report))
            ->assertOk()
            ->assertSee('CUSTOMER VISIT REPORT')
            ->assertSee('FR-INK-TS-03')
            ->assertSee('Machine : Rotogravure 8 warna')
            ->assertSee('No.Lot. Medium : LM-77')
            ->assertSee('2 bar')
            ->assertSee('HEAD OF TECHNICAL');
    }

    public function test_visit_date_in_the_future_is_refused(): void
    {
        $this->asPhone($this->paintTechnician)->postJson(route('api.v1.technician-reports.store'), [
            'form' => 'cat', 'visit_date' => '2026-11-05', 'customer_name' => 'PT A', 'purposes' => ['trial'], 'report' => 'Isi laporan',
        ])->assertUnprocessable()->assertJsonValidationErrors('visit_date');
    }

    public function test_only_the_author_can_edit_and_delete_from_the_phone(): void
    {
        $report = TechnicianReport::factory()->for($this->paintTechnician)->create();
        $update = ['form' => 'cat', 'visit_date' => '2026-11-04', 'customer_name' => 'PT Baru', 'purposes' => ['supervisi'], 'report' => 'Revisi laporan'];

        $this->asPhone($this->head)->postJson(route('api.v1.technician-reports.update', $report), $update)->assertForbidden();
        $this->asPhone($this->head)->getJson(route('api.v1.technician-reports.show', $report))->assertOk()->assertJsonPath('data.can_edit', false);
        $this->asPhone($this->outsider)->getJson(route('api.v1.technician-reports.show', $report))->assertForbidden();

        $this->asPhone($this->paintTechnician)->postJson(route('api.v1.technician-reports.update', $report), $update)
            ->assertOk()
            ->assertJsonPath('data.customer_name', 'PT Baru')
            ->assertJsonPath('data.purposes', ['supervisi']);

        $this->asPhone($this->paintTechnician)->deleteJson(route('api.v1.technician-reports.destroy', $report))->assertNoContent();
        $this->assertModelMissing($report);
    }

    public function test_share_link_needs_a_valid_signature_and_print_page_needs_access(): void
    {
        $report = TechnicianReport::factory()->for($this->paintTechnician)->create();

        $this->get(route('technician-reports.shared', $report))->assertForbidden();
        $this->get($report->shareUrl())->assertOk();

        $this->actingAs($this->outsider->user, 'web');
        $this->get(route('technician-reports.print', $report))->assertForbidden();

        $this->actingAs($this->head->user, 'web');
        $this->get(route('technician-reports.print', $report))->assertOk();
    }

    public function test_supervisor_sees_team_reports_on_the_website_but_outsiders_do_not(): void
    {
        $report = TechnicianReport::factory()->for($this->paintTechnician)->create(['customer_name' => 'PT Tim Sendiri']);
        TechnicianReport::factory()->ink()->for($this->inkTechnician)->create(['customer_name' => 'PT Tim Lain']);

        $this->actingAs($this->head->user, 'web');
        $this->get(TechnicianReportResource::getUrl('index'))->assertOk()->assertSee('PT Tim Sendiri')->assertDontSee('PT Tim Lain');
        $this->get(TechnicianReportResource::getUrl('view', ['record' => $report]))->assertOk()->assertSee('PT Tim Sendiri');
        $this->get(TechnicianReportResource::getUrl('edit', ['record' => $report]))->assertForbidden();

        $this->actingAs($this->outsider->user, 'web');
        $this->get(TechnicianReportResource::getUrl('view', ['record' => $report]))->assertNotFound();
    }

    public function test_technician_fills_and_edits_an_ink_report_on_the_website(): void
    {
        $this->actingAs($this->inkTechnician->user, 'web');

        Livewire::test(CreateTechnicianReport::class)
            ->assertSet('data.form', TechnicianReportForm::Ink->value)
            ->set('data.customer_name', 'PT Plastik Jaya')
            ->set('data.purposes', ['supervisi'])
            ->set('data.details.machine', 'Flexo 6 warna')
            ->set('data.report', 'Supervisi cetak berjalan baik.')
            ->call('submit')
            ->assertHasNoFormErrors();

        $report = TechnicianReport::sole();
        $this->assertSame(TechnicianReportForm::Ink, $report->form);
        $this->assertSame('Flexo 6 warna', $report->detail('machine'));
        $this->assertTrue($report->hasPurpose(TechnicianVisitPurpose::Supervision));
        $this->assertSame($this->inkTechnician->name, $report->sales_name);

        Livewire::test(EditTechnicianReport::class, ['record' => $report->id])
            ->assertSet('data.customer_name', 'PT Plastik Jaya')
            ->set('data.topic', 'Supervisi mesin baru')
            ->call('submit')
            ->assertHasNoFormErrors();

        $this->assertSame('Supervisi mesin baru', $report->refresh()->topic);
    }

    public function test_hrd_changes_the_document_number_printed_on_the_form(): void
    {
        Setting::put('technician_report.cat', ['document_no' => 'FR-CAT-TS-02', 'revision' => '03', 'issued_on' => '01-12-2026']);
        $report = TechnicianReport::factory()->for($this->paintTechnician)->create();

        $this->get($report->shareUrl())->assertOk()->assertSee('FR-CAT-TS-02')->assertSee(': 03')->assertDontSee('FR-CAT-TS-01');
        $this->assertSame('FR-INK-TS-03', TechnicianReportForm::Ink->documentInfo()['document_no']);
    }

    private function employee(PositionLevel $level, Department $department, ?Employee $supervisor = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }

    private function asPhone(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }
}
