<?php

namespace Tests\Feature;

use App\Enums\OvertimeTiming;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Filament\Pages\DocumentSettings;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\DocumentNumbering;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentNumberingTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
    }

    public function test_default_numbers_keep_the_old_format_and_restart_every_month(): void
    {
        $this->assertSame('SPL/202611/0001', DocumentNumbering::next('lembur', OvertimeRequest::withTrashed()));

        $this->employeeRequest(['code' => 'CT/202611/0007', 'kind' => RequestKind::Leave]);
        $this->assertSame('CT/202611/0008', DocumentNumbering::next('cuti', EmployeeRequest::withTrashed()));

        $this->travelTo('2026-12-01 08:00:00');
        $this->assertSame('CT/202612/0001', DocumentNumbering::next('cuti', EmployeeRequest::withTrashed()));
    }

    public function test_it_team_sets_iso_form_codes_and_prefixes_and_new_numbers_follow(): void
    {
        $this->hrd->syncRoles([User::ROLE_SUPER_ADMIN]);
        $this->employeeRequest(['code' => 'IZ/202611/0003', 'kind' => RequestKind::Permission]);

        $this->actingAs($this->hrd);

        Livewire::test(DocumentSettings::class)
            ->assertFormSet(['lembur.prefix' => 'SPL', 'lembur.form_code' => 'FR-GA-07', 'izin.form_code' => 'FR-HRGA-HR-02-02', 'sakit.form_code' => null])
            ->fillForm([
                'lembur.form_code' => 'FR-GA-07', 'lembur.revision' => '02', 'lembur.issued_on' => '2026-11-01',
                'cuti.form_code' => null,
                'izin.form_code' => 'FR-HRGA-HR-02-02', 'izin.revision' => '00', 'izin.issued_on' => '2019-10-02', 'izin.prefix' => 'si',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertSame('SI/202611/0001', DocumentNumbering::next('izin', EmployeeRequest::withTrashed()), 'Awalan diubah ke huruf besar dan urutan baru dimulai.');
        $this->assertSame('IZ/202611/0003', EmployeeRequest::sole()->code, 'Nomor lama tidak berubah.');
        $this->assertSame(['form_code' => 'FR-GA-07', 'revision' => '02', 'issued_on' => '2026-11-01'], DocumentNumbering::formHeader('lembur'), 'Revisi baru tersimpan.');
        $this->assertNull(DocumentNumbering::formHeader('cuti')['form_code'], 'Kode yang dikosongkan HRD tetap kosong.');
    }

    public function test_prefixes_must_be_unique_and_simple(): void
    {
        $this->hrd->syncRoles([User::ROLE_SUPER_ADMIN]);
        $this->actingAs($this->hrd);

        Livewire::test(DocumentSettings::class)
            ->fillForm(['cuti.prefix' => 'HRD CT/'])
            ->call('save')
            ->assertHasFormErrors(['cuti.prefix' => 'regex']);

        Livewire::test(DocumentSettings::class)
            ->fillForm(['izin.prefix' => 'CT'])
            ->call('save')
            ->assertHasErrors(['data.izin.prefix']);

        $this->assertSame('IZ', DocumentNumbering::prefix('izin'));
    }

    public function test_printed_forms_show_the_iso_box_like_the_paper_form(): void
    {
        DocumentNumbering::save([
            'lembur' => ['prefix' => 'SPL', 'form_code' => 'FR-GA-07', 'revision' => '01', 'issued_on' => '2023-05-15'],
            'izin' => ['prefix' => 'IZ', 'form_code' => 'FR-HRGA-HR-02-02', 'revision' => '00', 'issued_on' => '2019-10-02'],
        ]);

        $department = Department::factory()->create(['name' => 'Produksi Tinta']);
        $employee = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => $department->id, 'name' => 'Joko Santoso', 'nik' => 'EMP-77']);

        $permission = $this->employeeRequest(['code' => 'IZ/202611/0001', 'employee_id' => $employee->id, 'kind' => RequestKind::Permission, 'reason' => 'Mengurus KTP']);

        $overtime = OvertimeRequest::create([
            'code' => 'SPL/202611/0001', 'requester_employee_id' => $employee->id, 'department_id' => $department->id,
            'work_date' => '2026-11-06', 'timing' => OvertimeTiming::AfterShift, 'start_at' => '2026-11-06 17:00:00', 'end_at' => '2026-11-06 20:00:00',
            'break_minutes' => 0, 'work_description' => 'Bongkar kontainer', 'location' => 'Gudang 1', 'status' => RequestStatus::Pending, 'created_by_user_id' => $employee->user_id,
        ]);
        $overtime->participants()->create(['employee_id' => $employee->id, 'regular_start_at' => '2026-11-06 08:00:00', 'regular_end_at' => '2026-11-06 17:00:00']);

        $this->actingAs($this->hrd)->get(route('employee-requests.print', $permission))
            ->assertOk()
            ->assertSeeInOrder(['SURAT IJIN', 'FR-HRGA-HR-02-02', '00', '02-10-2019', 'IZ/202611/0001', 'Joko Santoso', 'Produksi Tinta', 'Mengurus KTP']);

        $this->get(route('overtime.print', $overtime))
            ->assertOk()
            ->assertSeeInOrder(['SURAT PERINTAH LEMBUR', 'FR-GA-07', '01', '15-05-2023', 'SPL/202611/0001', 'Joko Santoso', 'EMP-77', '17:00', '20:00', 'Bongkar kontainer']);

        $outsider = User::factory()->create();
        $outsider->assignRole(User::ROLE_EMPLOYEE);
        $this->actingAs($outsider)->get(route('employee-requests.print', $permission))->assertForbidden();
        $this->get(route('overtime.print', $overtime))->assertForbidden();
    }

    public function test_only_hrd_and_it_can_open_the_page(): void
    {
        $employee = User::factory()->create();
        $employee->assignRole(User::ROLE_EMPLOYEE);

        $this->actingAs($employee)->get(DocumentSettings::getUrl())->assertForbidden();
        $this->actingAs($this->hrd)->get(DocumentSettings::getUrl())->assertOk()->assertSee('Surat Perintah Lembur (SPL)');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function employeeRequest(array $attributes): EmployeeRequest
    {
        return EmployeeRequest::create([
            'employee_id' => $attributes['employee_id'] ?? Employee::factory()->create()->id,
            'start_date' => '2026-11-05',
            'end_date' => '2026-11-05',
            'days' => 1,
            'reason' => 'Keperluan keluarga',
            'status' => RequestStatus::Pending,
            ...$attributes,
        ]);
    }
}
