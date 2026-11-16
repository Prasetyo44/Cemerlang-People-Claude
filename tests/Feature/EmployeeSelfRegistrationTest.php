<?php

namespace Tests\Feature;

use App\Enums\BiodataStatus;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\MyBiodata;
use App\Filament\Resources\EmployeeBiodata\Pages\ViewEmployeeBiodata;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeSelfRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->employee = Employee::factory()->create(['nik' => '1024', 'user_id' => null, 'email' => null]);
    }

    public function test_employee_registers_on_the_phone_fills_biodata_and_waits_for_hrd(): void
    {
        $response = $this->postJson(route('api.v1.auth.register'), [
            'nik' => '1024', 'phone' => '081234567890', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'device_id' => 'hp-1',
        ])->assertCreated()
            ->assertJsonPath('employee.registration_pending', true)
            ->assertJsonPath('employee.biodata_status', BiodataStatus::Empty->value);

        $user = $this->employee->refresh()->user;
        $this->assertNotNull($user->self_registered_at);
        $this->assertTrue($user->hasRole(User::ROLE_EMPLOYEE));
        Notification::assertSentTo($this->hrd, ActivityNotice::class);

        $headers = ['Authorization' => 'Bearer '.$response->json('token'), 'X-Device-Id' => 'hp-1', 'Accept' => 'application/json'];

        $this->getJson(route('api.v1.attendances.index'), $headers)->assertForbidden()->assertJsonPath('code', 'registration_pending');
        $this->getJson(route('api.v1.my.biodata'), $headers)->assertOk()->assertJsonPath('editable', true)->assertJsonPath('has_ktp_photo', false);

        $this->post(route('api.v1.my.biodata.update'), [...$this->biodata(), 'ktp_photo' => null], $headers)->assertUnprocessable()->assertJsonValidationErrors('ktp_photo');
        $this->post(route('api.v1.my.biodata.update'), [...$this->biodata(), 'ktp_photo' => UploadedFile::fake()->image('ktp.jpg')], $headers)
            ->assertOk()
            ->assertJsonPath('status', BiodataStatus::Submitted->value)
            ->assertJsonPath('has_ktp_photo', true)
            ->assertJsonPath('data.birth_date', '1995-04-12');

        $this->assertSame('081298765432', $this->employee->refresh()->phone);
        $this->getJson(route('api.v1.attendances.index'), $headers)->assertForbidden();

        EmployeePayrollProfile::factory()->create(['employee_id' => $this->employee->id, 'npwp' => null, 'bank_account_number' => null, 'bank_account_name' => null]);
        auth()->forgetGuards();
        $this->actingAs($this->hrd, 'web');
        Livewire::test(ViewEmployeeBiodata::class, ['record' => $this->employee->biodata->getRouteKey()])->callAction('verify');
        auth()->forgetGuards();

        $this->assertSame(BiodataStatus::Verified, $this->employee->biodata->refresh()->status);
        $this->assertSame('1234567890', $this->employee->payrollProfile->refresh()->bank_account_number);
        Notification::assertSentTo($user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === 'Biodata Anda sudah diverifikasi HRD');

        $this->getJson(route('api.v1.attendances.index'), $headers)->assertOk();
        $this->post(route('api.v1.my.biodata.update'), $this->biodata(), $headers)->assertUnprocessable();
    }

    public function test_registration_needs_a_known_nik_without_an_account(): void
    {
        $data = ['phone' => '081234567890', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'device_id' => 'hp-1'];

        $this->postJson(route('api.v1.auth.register'), [...$data, 'nik' => '9999'])->assertUnprocessable()->assertJsonPath('message', 'NIK tidak ditemukan. Pastikan NIK sama dengan yang diberikan HRD.');

        $taken = Employee::factory()->create(['nik' => '2048', 'user_id' => User::factory()]);
        $this->postJson(route('api.v1.auth.register'), [...$data, 'nik' => $taken->nik])->assertUnprocessable();
    }

    public function test_login_and_register_pages_link_to_each_other_clearly(): void
    {
        $this->get(route('filament.admin.auth.login'))->assertOk()
            ->assertSee('Daftar akun baru')
            ->assertSee(route('filament.admin.auth.register'), false)
            ->assertDontSee('buat akun baru');

        $this->get(route('filament.admin.auth.register'))->assertOk()
            ->assertSee('Sudah punya akun? Masuk')
            ->assertSee(route('filament.admin.auth.login'), false);
    }

    public function test_employee_registers_on_the_website_logs_in_with_nik_and_is_held_on_the_biodata_page(): void
    {
        Livewire::test(Register::class)
            ->fillForm(['nik' => '1024', 'phone' => '081234567890', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123'])
            ->call('register')
            ->assertHasNoFormErrors();

        $user = $this->employee->refresh()->user;
        $this->assertStringEndsWith('@karyawan.cemerlang.invalid', $user->email);
        $this->assertTrue(password_verify('rahasia123', $user->password));

        auth()->logout();
        Livewire::test(Login::class)->fillForm(['email' => '1024', 'password' => 'rahasia123'])->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);

        $this->get('/')->assertRedirect(MyBiodata::getUrl());
        $this->get(MyBiodata::getUrl())->assertOk()->assertSee('Lengkapi biodata');

        Livewire::test(MyBiodata::class)
            ->fillForm([...$this->biodata(), 'ktp_photo' => UploadedFile::fake()->image('ktp.jpg')])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(BiodataStatus::Submitted, $this->employee->biodata->refresh()->status);
        $this->assertSame('Foto KTP.jpg', $this->employee->biodata->ktpPhoto->original_name);
    }

    public function test_hrd_asks_for_revision_or_rejects_a_registration(): void
    {
        $this->postJson(route('api.v1.auth.register'), ['nik' => '1024', 'phone' => '081234567890', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'device_id' => 'hp-1'])->assertCreated();
        $biodata = $this->employee->refresh()->biodata;
        $biodata->update(['status' => BiodataStatus::Submitted]);

        auth()->forgetGuards();
        $this->actingAs($this->hrd, 'web');
        Livewire::test(ViewEmployeeBiodata::class, ['record' => $biodata->getRouteKey()])
            ->callAction('requestRevision', ['note' => 'Foto KTP buram'])
            ->assertHasNoActionErrors();
        $this->assertSame(BiodataStatus::NeedsRevision, $biodata->refresh()->status);
        $this->assertSame('Foto KTP buram', $biodata->review_note);

        Livewire::test(ViewEmployeeBiodata::class, ['record' => $biodata->getRouteKey()])->callAction('rejectRegistration');

        $this->assertNull($this->employee->refresh()->user_id);
        $this->assertNull($this->employee->biodata);
        $this->assertSame(1, User::query()->count());
    }

    public function test_accounts_created_by_hrd_keep_working_without_biodata(): void
    {
        $user = User::factory()->create();
        $user->assignRole(User::ROLE_EMPLOYEE);
        $this->employee->update(['user_id' => $user->id]);

        $this->assertFalse($user->awaitsRegistrationApproval());
        $this->actingAs($user)->get(MyBiodata::getUrl())->assertOk()->assertSee('Lengkapi biodata Anda');
    }

    /**
     * @return array<string, mixed>
     */
    private function biodata(): array
    {
        return [
            'ktp_number' => '3603011204950001', 'birth_place' => 'Tangerang', 'birth_date' => '1995-04-12', 'gender' => 'L',
            'religion' => 'islam', 'marital_status' => 'menikah', 'children_count' => 2, 'blood_type' => 'O', 'last_education' => 'sma',
            'phone' => '081298765432', 'ktp_address' => 'Jl. Raya Serang Km 12, Tangerang', 'domicile_address' => 'Perumahan Citra Raya Blok A1',
            'emergency_name' => 'Siti Aminah', 'emergency_relation' => 'Istri', 'emergency_phone' => '081211112222',
            'bank_account_number' => '1234567890', 'bank_account_name' => 'Budi Santoso', 'npwp' => null,
        ];
    }
}
