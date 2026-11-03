<?php

namespace Tests\Feature;

use App\Enums\GateVehicleType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\SupplierVehicleChecks\Pages\ManageSupplierVehicleChecks;
use App\Filament\Resources\SupplierVehicleChecks\Pages\ViewSupplierVehicleCheck;
use App\Models\Employee;
use App\Models\SecurityGuard;
use App\Models\SupplierVehicleCheck;
use App\Models\User;
use App\Services\SupplierVehicleService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SupplierVehicleCheckTest extends TestCase
{
    use RefreshDatabase;

    private SupplierVehicleService $service;

    private User $guard;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 09:15:00');
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(SupplierVehicleService::class);

        $this->guard = User::factory()->create();
        $this->guard->assignRole(User::ROLE_SECURITY);
        SecurityGuard::factory()->create(['user_id' => $this->guard->id, 'guard_code' => 'SEC-0001']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_security_records_a_supplier_arrival_and_departure(): void
    {
        $check = $this->service->arrive($this->arrival(['vehicle_plate' => ' b  9876 kl ']), [UploadedFile::fake()->image('sj.jpg')], $this->guard);

        $this->assertSame('B 9876 KL', $check->vehicle_plate);
        $this->assertSame('SUP/20261104/001', $check->code);
        $this->assertSame('2026-11-04 09:15', $check->arrived_at->format('Y-m-d H:i'));
        $this->assertCount(1, $check->attachments);
        $this->assertTrue($check->isInside());

        try {
            $this->service->arrive($this->arrival(['vehicle_plate' => 'B 9876 KL']), [], $this->guard);
            $this->fail('Kendaraan yang masih di dalam tidak boleh dicatat masuk lagi.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('masih tercatat di dalam', $exception->getMessage());
        }

        CarbonImmutable::setTestNow('2026-11-04 10:40:00');
        $this->service->depart($check, $this->guard, 'Barang diterima gudang');

        $this->assertSame('1 j 25 m', $check->refresh()->durationLabel());
        $this->assertSame('Barang diterima gudang', $check->departure_note);

        $employee = Employee::factory()->create(['user_id' => User::factory()]);
        $this->expectException(BusinessRuleException::class);
        $this->service->arrive($this->arrival(), [], $employee->user);
    }

    public function test_the_web_pages_record_arrival_and_departure(): void
    {
        $this->actingAs($this->guard);

        Livewire::test(ManageSupplierVehicleChecks::class)
            ->callAction('arrive', data: $this->arrival(['vehicle_type' => GateVehicleType::Motorcycle->value]))
            ->assertHasNoActionErrors();

        $check = SupplierVehicleCheck::query()->sole();
        $this->assertSame(GateVehicleType::Motorcycle, $check->vehicle_type);

        Livewire::test(ManageSupplierVehicleChecks::class)
            ->assertCanSeeTableRecords([$check])
            ->assertSee('PT Kertas Jaya');

        Livewire::test(ViewSupplierVehicleCheck::class, ['record' => $check->getRouteKey()])
            ->assertSee('Kertas karton 20 bal')
            ->callAction('depart', data: ['note' => null])
            ->assertHasNoActionErrors();

        $this->assertFalse($check->refresh()->isInside());

        $staff = Employee::factory()->create(['user_id' => User::factory()]);
        $this->actingAs($staff->user)->get('/kendaraan-supplier')->assertForbidden();
    }

    public function test_the_phone_app_records_suppliers(): void
    {
        $this->guard->device()->create(['device_id' => 'hp-pos']);
        $api = fn () => $this->actingAs($this->guard, 'sanctum')->withHeader('X-Device-Id', 'hp-pos');

        $api()->getJson('/api/v1/gate/suppliers/options')->assertOk()->assertJsonCount(3, 'vehicle_types');

        $id = $api()->post('/api/v1/gate/suppliers', [...$this->arrival(), 'photos' => [UploadedFile::fake()->image('barang.jpg')]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.is_inside', true)->json('data.id');

        $api()->getJson('/api/v1/gate/suppliers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.supplier_name', 'PT Kertas Jaya');
        $api()->getJson('/api/v1/gate/suppliers/options')->assertJsonPath('suppliers.0', 'PT Kertas Jaya');
        $api()->postJson("/api/v1/gate/suppliers/{$id}/out", ['note' => null])->assertOk()->assertJsonPath('data.is_inside', false);
        $api()->getJson('/api/v1/gate/suppliers')->assertJsonCount(0, 'data');
        $api()->getJson('/api/v1/gate/suppliers?filter=hari_ini')->assertJsonCount(1, 'data');
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function arrival(array $override = []): array
    {
        return [
            'vehicle_plate' => 'B 9876 KL',
            'vehicle_type' => GateVehicleType::Truck->value,
            'driver_name' => 'Pak Darto',
            'supplier_name' => 'PT Kertas Jaya',
            'goods' => 'Kertas karton 20 bal',
            'delivery_note_number' => 'SJ-0912',
            'note' => null,
            ...$override,
        ];
    }
}
