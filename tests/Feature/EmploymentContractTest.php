<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\EmploymentType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmploymentContracts\Pages\ListEmploymentContracts;
use App\Filament\Resources\EmploymentContracts\Pages\ViewEmploymentContract;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\EmploymentContract;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmploymentContractService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EmploymentContractTest extends TestCase
{
    use RefreshDatabase;

    private EmploymentContractService $service;

    private User $hrd;

    private User $director;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(EmploymentContractService::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->director = Employee::factory()->create(['user_id' => User::factory(), 'name' => 'Budi Santoso'])->user;
        $this->director->assignRole(User::ROLE_DIRECTOR);
        $this->employee = Employee::factory()->create(['user_id' => User::factory(), 'name' => 'Joko Susilo', 'employment_type' => EmploymentType::Contract]);
        $this->employee->user->assignRole(User::ROLE_EMPLOYEE);
        EmployeePayrollProfile::factory()->create(['employee_id' => $this->employee->id, 'base_salary' => 5_000_000, 'fixed_allowance' => 500_000]);
    }

    public function test_full_flow_hrd_director_then_employee_from_the_phone(): void
    {
        $contract = $this->service->create($this->pkwt(), $this->hrd);
        $this->assertSame(ContractStatus::Draft, $contract->status);
        $this->assertStringStartsWith('PK/', $contract->code);

        $this->service->submit($contract, $this->hrd);
        $this->assertStringContainsString('perlu tanda tangan Direksi', $this->director->notifications()->sole()->data['title']);
        $this->assertSame(['amount' => 5_500_000, 'period' => 'bulan'], $this->service->suggestedWage($contract));

        $this->service->signAsCompany($contract, $this->director, 5_500_000, 'bulan', $this->signatureDataUrl(), '10.0.0.1', 'President Director');
        $contract->refresh();
        $this->assertSame(ContractStatus::AwaitingEmployee, $contract->status);
        $this->assertStringContainsString('Budi Santoso, President Director', $contract->body);
        $this->assertStringContainsString('selama 12 bulan', $contract->body);
        $this->assertStringContainsString(EmploymentContract::WAGE_PLACEHOLDER, $contract->body, 'Upah tidak ditulis langsung di isi kontrak.');
        $this->assertSame($contract->computeHash(), $contract->body_hash);
        Storage::disk('local')->assertExists($contract->company_signature_path);

        $this->assertStringContainsString('Rp5.500.000 per bulan', $contract->bodyFor($this->employee->user));
        $this->assertStringContainsString('Rp5.500.000 per bulan', $contract->bodyFor($this->director));
        $this->assertStringNotContainsString('5.500.000', $contract->bodyFor($this->hrd), 'HRD tidak melihat nominal gaji.');

        $api = $this->asPhone();
        $api->getJson(route('api.v1.my.contracts'))->assertOk()
            ->assertJsonPath('data.0.can_sign', true)
            ->assertJsonPath('data.0.wage', 'Rp5.500.000 per bulan');

        $api->post(route('api.v1.my.contracts.sign', $contract), ['signature' => $this->signatureFile()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('agreed');

        $api->post(route('api.v1.my.contracts.sign', $contract), ['signature' => $this->signatureFile(), 'agreed' => '1'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', 'ditandatangani');

        $contract->refresh();
        $this->assertSame(ContractStatus::Signed, $contract->status);
        $this->assertStringContainsString('Aplikasi HP', $contract->employee_signed_device);
        $this->assertSame('2027-10-31', $this->employee->refresh()->contract_end_date->toDateString(), 'Akhir kontrak di data karyawan ikut diperbarui.');
        $this->assertTrue($this->hrd->notifications()->exists());

        $this->flushSession();
        $this->actingAs($this->hrd)->get(route('contracts.print', $contract))->assertOk()
            ->assertSee('Jejak tanda tangan elektronik')->assertSee($contract->body_hash)->assertDontSee('5.500.000');
    }

    public function test_rules_on_terms_signers_and_tampering(): void
    {
        try {
            $this->service->create([...$this->pkwt(), 'end_date' => '2032-01-01'], $this->hrd);
            $this->fail('PKWT lebih dari 5 tahun ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('paling lama 60 bulan', $exception->getMessage());
        }

        try {
            $this->service->create(['employee_id' => $this->employee->id, 'type' => 'pkwtt', 'start_date' => '2026-11-01', 'probation_months' => 4], $this->hrd);
            $this->fail('Masa percobaan lebih dari 3 bulan ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Masa percobaan', $exception->getMessage());
        }

        $contract = $this->service->create($this->pkwt(), $this->hrd);
        $this->assertFalse(EmploymentContractService::canSignForCompany($this->director, $contract), 'Draft belum bisa ditandatangani.');
        $this->service->submit($contract, $this->hrd);

        $ownContract = $this->service->create([...$this->pkwt(), 'employee_id' => $this->director->employee->id], $this->hrd);
        $this->service->submit($ownContract, $this->hrd);
        $this->assertFalse(EmploymentContractService::canSignForCompany($this->director, $ownContract), 'Direksi tidak menandatangani kontraknya sendiri.');

        try {
            $this->service->signAsCompany($contract, $this->director, 5_500_000, 'bulan', 'data:image/png;base64,', null, 'Direktur');
            $this->fail('Tanda tangan kosong ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Tanda tangan belum diisi', $exception->getMessage());
        }

        $this->service->signAsCompany($contract, $this->director, 5_500_000, 'bulan', $this->signatureDataUrl(), null, 'Direktur');
        $contract->refresh()->forceFill(['wage_amount' => 9_000_000])->save();

        $this->expectExceptionMessage('tidak cocok');
        $this->service->signAsEmployee($contract->refresh(), $this->employee->user, true, $this->signatureDataUrl(), null, null);
    }

    public function test_panel_pages_for_hrd_director_and_employee(): void
    {
        $this->actingAs($this->hrd);
        Livewire::test(ListEmploymentContracts::class)
            ->callAction('create', data: ['employee_id' => $this->employee->id, 'type' => 'pkwtt', 'start_date' => '2026-11-01', 'probation_months' => 3, 'extra_terms' => 'Mendapat fasilitas mes karyawan.'])
            ->assertHasNoActionErrors();
        $contract = EmploymentContract::query()->sole();

        Livewire::test(ViewEmploymentContract::class, ['record' => $contract->getRouteKey()])
            ->assertSee('Mendapat fasilitas mes karyawan.')
            ->assertSee('Masa percobaan berlaku 3 bulan')
            ->assertActionHidden('signAsCompany')
            ->callAction('submit')
            ->assertHasNoActionErrors();

        $this->flushSession();
        $this->actingAs($this->employee->user);
        $this->get(route('filament.admin.resources.kontrak-kerja.view', $contract))->assertNotFound();

        $this->flushSession();
        $this->actingAs($this->director);
        Livewire::test(ViewEmploymentContract::class, ['record' => $contract->getRouteKey()])
            ->mountAction('signAsCompany')
            ->assertSchemaStateSet(['wage_amount' => 5_500_000, 'wage_period' => 'bulan'])
            ->fillForm(['wage_amount' => 6_000_000, 'signer_title' => 'President Director', 'signature' => $this->signatureDataUrl()])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame(ContractStatus::AwaitingEmployee, $contract->refresh()->status);

        $this->flushSession();
        $this->actingAs($this->employee->user);
        Livewire::test(ViewEmploymentContract::class, ['record' => $contract->getRouteKey()])
            ->assertSee('Rp6.000.000 per bulan')
            ->callAction('signAsEmployee', data: ['signature' => $this->signatureDataUrl(), 'agreed' => false])
            ->assertHasActionErrors(['agreed'])
            ->fillForm(['agreed' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->employee->refresh();
        $this->assertSame(ContractStatus::Signed, $contract->refresh()->status);
        $this->assertSame(EmploymentType::Permanent, $this->employee->employment_type);
        $this->assertNull($this->employee->contract_end_date);
        $this->assertSame('2027-01-31', $this->employee->probation_end_date->toDateString());
        $this->assertStringStartsWith('Web', $contract->employee_signed_device);
    }

    public function test_only_it_changes_the_contract_template(): void
    {
        $this->actingAs($this->hrd);
        $original = Setting::get('contracts.template_pkwt');

        try {
            Livewire::test(ListEmploymentContracts::class)
                ->assertActionVisible('templates')
                ->callAction('templates', data: ['pkwt' => 'Diubah HRD', 'pkwtt' => 'Diubah HRD']);
        } catch (\Throwable) {
            // Penolakan 403 untuk HRD.
        }

        $this->assertSame($original, Setting::get('contracts.template_pkwt'), 'HRD hanya bisa melihat template.');

        $it = User::factory()->create();
        $it->assignRole(User::ROLE_SUPER_ADMIN);
        $this->flushSession();
        $this->actingAs($it);
        Livewire::test(ListEmploymentContracts::class)
            ->callAction('templates', data: ['pkwt' => 'PKWT {nama} upah {upah}', 'pkwtt' => 'PKWTT {nama}'])
            ->assertHasNoActionErrors();

        $this->assertSame('PKWT {nama} upah {upah}', Setting::get('contracts.template_pkwt'));
        $contract = $this->service->create($this->pkwt(), $this->hrd);
        $this->assertSame('PKWT Joko Susilo upah {upah}', $this->service->render($contract));
    }

    /**
     * @return array<string, mixed>
     */
    private function pkwt(): array
    {
        return ['employee_id' => $this->employee->id, 'type' => 'pkwt', 'start_date' => '2026-11-01', 'end_date' => '2027-10-31', 'work_location' => 'Pabrik Tangerang'];
    }

    private function signaturePng(): string
    {
        $image = imagecreatetruecolor(300, 120);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $ink = imagecolorallocate($image, 17, 24, 39);
        imagesetthickness($image, 3);
        imageline($image, 20, 90, 120, 20, $ink);
        imageline($image, 120, 20, 180, 100, $ink);
        imageline($image, 180, 100, 280, 30, $ink);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function signatureDataUrl(): string
    {
        return 'data:image/png;base64,'.base64_encode($this->signaturePng());
    }

    private function signatureFile(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ttd');
        file_put_contents($path, $this->signaturePng());

        return new UploadedFile($path, 'tanda-tangan.png', 'image/png', null, true);
    }

    private function asPhone(): static
    {
        $this->employee->user->device()->firstOrCreate([], ['device_id' => 'hp-joko', 'device_name' => 'Samsung A15', 'app_version' => '1.15.0']);

        return $this->actingAs($this->employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-joko');
    }
}
