<?php

namespace Tests\Feature;

use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\GatePasses\GatePassResource;
use App\Filament\Resources\GatePasses\Pages\ManageGatePasses;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\GatePass;
use App\Models\SecurityGuard;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\GatePassService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class GatePassTest extends TestCase
{
    use RefreshDatabase;

    private GatePassService $service;

    private User $guard;

    private User $hrd;

    private Employee $supervisor;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 09:15:00');
        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(GatePassService::class);

        $this->guard = User::factory()->create();
        $this->guard->assignRole(User::ROLE_SECURITY);
        SecurityGuard::factory()->create(['user_id' => $this->guard->id, 'guard_code' => 'SEC-0001']);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->supervisor = Employee::factory()->create(['user_id' => User::factory()]);
        $this->staff = Employee::factory()->create(['user_id' => User::factory(), 'supervisor_id' => $this->supervisor->id]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_field_duty_with_an_approved_request_is_linked_and_needs_a_cabin_photo_for_cars(): void
    {
        $permit = $this->permit(RequestKind::FieldDuty);
        $data = $this->outData(['vehicle_type' => GateVehicleType::Car->value, 'vehicle_plate' => 'b 1234 xyz', 'is_company_vehicle' => true, 'driver_name' => 'Pak Udin']);

        try {
            $this->service->checkOut($data, [], $this->guard);
            $this->fail('Mobil wajib difoto bagian dalamnya.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('bagian dalam kendaraan', $exception->getMessage());
        }

        $pass = $this->service->checkOut($data, ['cabin' => UploadedFile::fake()->image('kabin.jpg')], $this->guard);

        $this->assertSame($permit->id, $pass->employee_request_id);
        $this->assertFalse($pass->without_permit);
        $this->assertSame('B 1234 XYZ', $pass->vehicle_plate);
        $this->assertSame($this->staff->name, $pass->person_name);
        $this->assertSame('Keluar - Dalam kendaraan.jpg', $pass->attachments()->sole()->original_name);
        Notification::assertNothingSent();

        $this->expectException(BusinessRuleException::class);
        $this->service->checkOut($data, ['cabin' => UploadedFile::fake()->image('kabin.jpg')], $this->guard);
    }

    public function test_leaving_without_an_approved_permit_is_recorded_and_hrd_and_supervisor_are_told(): void
    {
        $this->permit(RequestKind::Permission, RequestStatus::Pending);

        $pass = $this->service->checkOut($this->outData(['kind' => GatePassKind::Permission->value]), [], $this->guard);

        $this->assertTrue($pass->without_permit);
        Notification::assertSentTo([$this->hrd, $this->supervisor->user], ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'keluar tanpa Izin keluar'));
    }

    public function test_delivery_needs_a_delivery_note_and_its_photo_and_return_is_recorded_with_photos(): void
    {
        $data = $this->outData([
            'kind' => GatePassKind::Delivery->value,
            'employee_id' => null,
            'person_name' => 'Sopir ekspedisi',
            'vehicle_type' => GateVehicleType::Truck->value,
            'vehicle_plate' => 'B 9001 KJA',
            'driver_name' => 'Andi',
            'goods' => '40 pail tinta',
        ]);

        try {
            $this->service->checkOut($data, ['cabin' => UploadedFile::fake()->image('bak.jpg')], $this->guard);
            $this->fail('Pengiriman wajib surat jalan.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('surat jalan', $exception->getMessage());
        }

        $pass = $this->service->checkOut([...$data, 'delivery_note_number' => 'SJ-0451'], [
            'cabin' => UploadedFile::fake()->image('bak.jpg'),
            'delivery_note' => UploadedFile::fake()->image('sj.jpg'),
        ], $this->guard);
        $this->assertFalse($pass->without_permit);

        CarbonImmutable::setTestNow('2026-11-04 15:40:00');

        try {
            $this->service->checkIn($pass, $this->guard, null, []);
            $this->fail('Truk kembali juga wajib difoto.');
        } catch (BusinessRuleException) {
        }

        $this->service->checkIn($pass, $this->guard, 'Bak kosong', ['cabin' => UploadedFile::fake()->image('bak2.jpg')]);

        $this->assertSame('15:40', $pass->refresh()->in_at->format('H:i'));
        $this->assertSame(3, $pass->attachments()->count());
        $this->assertTrue($pass->attachments()->where('original_name', 'Kembali - Dalam kendaraan.jpg')->exists());
    }

    public function test_the_detail_page_shows_the_photos_and_each_photo_opens(): void
    {
        $pass = $this->service->checkOut($this->outData(), ['person' => UploadedFile::fake()->image('orang.jpg')], $this->guard);
        $photo = $pass->attachments()->sole();
        $this->assertStringContainsString('/', $photo->original_name);

        $this->actingAs($this->hrd)->get(GatePassResource::getUrl('view', ['record' => $pass]))
            ->assertOk()
            ->assertSee(route('attachments.show', $photo), false);
        $this->actingAs($this->hrd)->get(route('attachments.show', $photo))->assertOk();
    }

    public function test_only_security_or_hrd_can_record(): void
    {
        $this->expectException(BusinessRuleException::class);

        $this->service->checkOut($this->outData(['kind' => GatePassKind::Other->value]), [], $this->staff->user);
    }

    public function test_security_logs_in_on_the_phone_with_the_guard_code_and_records_from_the_app(): void
    {
        $this->guard->update(['password' => 'rahasia123']);
        $permit = $this->permit(RequestKind::FieldDuty);

        $token = $this->postJson(route('api.v1.auth.login'), ['login' => 'SEC-0001', 'password' => 'rahasia123', 'device_id' => 'hp-pos', 'device_name' => 'Pos 1'])
            ->assertOk()
            ->assertJsonPath('employee', null)
            ->assertJsonPath('guard.code', 'SEC-0001')
            ->json('token');

        $api = fn () => $this->withToken($token)->withHeader('X-Device-Id', 'hp-pos');
        $api()->getJson(route('api.v1.me'))->assertOk()->assertJsonPath('guard.code', 'SEC-0001');
        $api()->getJson(route('api.v1.attendances.index'))->assertForbidden();
        $api()->getJson(route('api.v1.gate.permits'))->assertOk()->assertJsonPath('data.0.code', $permit->code);

        $id = $api()->post(route('api.v1.gate.out'), [
            ...$this->outData(['vehicle_type' => GateVehicleType::Motorcycle->value, 'vehicle_plate' => 'B 3321 TT']),
            'photos' => ['person' => UploadedFile::fake()->image('orang.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.permit_code', $permit->code)
            ->assertJsonPath('data.photo_count', 1)
            ->json('data.id');

        $api()->getJson(route('api.v1.gate.index'))->assertOk()->assertJsonPath('data.0.id', $id);
        $api()->getJson(route('api.v1.gate.permits'))->assertOk()->assertJsonPath('data.0.is_outside', true);
        $api()->postJson(route('api.v1.gate.in', $id), ['note' => 'Kembali dari customer'])->assertOk()->assertJsonPath('data.is_outside', false);
        $api()->getJson(route('api.v1.gate.index'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_security_clocks_in_and_out_of_a_shift_from_the_phone_at_the_post(): void
    {
        $branch = Branch::factory()->create(['latitude' => -6.1783, 'longitude' => 106.8, 'radius_m' => 100]);
        $this->guard->securityGuard->update(['branch_id' => $branch->id]);
        $this->guard->device()->create(['device_id' => 'hp-pos']);
        $api = fn () => $this->actingAs($this->guard, 'sanctum')->withHeader('X-Device-Id', 'hp-pos');

        $api()->getJson(route('api.v1.gate.shift'))->assertOk()->assertJsonPath('open_shift', null)->assertJsonPath('guard.code', 'SEC-0001');
        $api()->postJson(route('api.v1.gate.shift.clock'), ['direction' => 'in', 'latitude' => -6.19, 'longitude' => 106.8, 'accuracy' => 10])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'lokasi jaga'));
        $api()->postJson(route('api.v1.gate.shift.clock'), ['direction' => 'out', 'latitude' => -6.1783, 'longitude' => 106.8, 'accuracy' => 10])->assertUnprocessable();

        $api()->postJson(route('api.v1.gate.shift.clock'), ['direction' => 'in', 'latitude' => -6.1783, 'longitude' => 106.8, 'accuracy' => 10])
            ->assertOk()->assertJsonPath('data.check_out_at', null);
        $api()->getJson(route('api.v1.gate.shift'))->assertOk()->assertJsonPath('open_shift.check_out_at', null)->assertJsonCount(1, 'history');

        $api()->postJson(route('api.v1.gate.shift.clock'), ['direction' => 'out', 'latitude' => -6.1783, 'longitude' => 106.8])->assertOk();
        $api()->getJson(route('api.v1.gate.shift'))->assertOk()->assertJsonPath('open_shift', null);
    }

    public function test_employees_cannot_use_the_gate_api(): void
    {
        $this->staff->user->device()->create(['device_id' => 'hp-staff']);

        $this->actingAs($this->staff->user, 'sanctum')->withHeader('X-Device-Id', 'hp-staff')
            ->getJson(route('api.v1.gate.index'))->assertForbidden();
        $this->actingAs($this->staff->user, 'sanctum')->withHeader('X-Device-Id', 'hp-staff')
            ->getJson(route('api.v1.gate.shift'))->assertForbidden();
    }

    public function test_security_records_from_the_website_and_sees_who_is_outside(): void
    {
        $this->permit(RequestKind::FieldDuty);
        $this->actingAs($this->guard);

        $this->get(ManageGatePasses::getUrl())->assertOk()->assertSee('Keluar-Masuk');

        Livewire::test(ManageGatePasses::class)
            ->callAction('checkOut', [
                'kind' => GatePassKind::FieldDuty->value,
                'employee_id' => $this->staff->id,
                'vehicle_type' => GateVehicleType::None->value,
                'destination' => 'Customer Cikarang',
                'purpose' => 'Presentasi produk',
            ])
            ->assertHasNoActionErrors();

        $pass = GatePass::query()->sole();
        $this->assertNotNull($pass->employee_request_id);

        Livewire::test(ManageGatePasses::class)
            ->assertCanSeeTableRecords([$pass])
            ->callTableAction('checkIn', $pass, ['note' => 'Kembali'])
            ->assertHasNoTableActionErrors();

        $this->assertFalse($pass->refresh()->isOutside());
    }

    private function permit(RequestKind $kind, RequestStatus $status = RequestStatus::Approved): EmployeeRequest
    {
        return EmployeeRequest::query()->create([
            'code' => 'REQ/'.fake()->unique()->numerify('####'),
            'employee_id' => $this->staff->id,
            'kind' => $kind,
            'start_date' => '2026-11-04',
            'end_date' => '2026-11-04',
            'days' => 1,
            'reason' => 'Kunjungan customer',
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function outData(array $override = []): array
    {
        return [
            'kind' => GatePassKind::FieldDuty->value,
            'employee_id' => $this->staff->id,
            'vehicle_type' => GateVehicleType::None->value,
            'destination' => 'Customer Cikarang',
            'purpose' => 'Presentasi produk tinta',
            ...$override,
        ];
    }
}
