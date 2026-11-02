<?php

namespace Tests\Feature\Api;

use App\Enums\PositionLevel;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurchaseApiTest extends TestCase
{
    use RefreshDatabase;

    private Employee $gm;

    private Employee $head;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $department = Department::factory()->create(['name' => 'Produksi']);
        $this->gm = $this->employee(PositionLevel::GeneralManager, $department, null);
        $this->head = $this->employee(PositionLevel::Kepala, $department, $this->gm);
        $this->staff = $this->employee(PositionLevel::Staff, $department, $this->head);
    }

    public function test_head_submits_from_the_phone_and_the_gm_approves(): void
    {
        $this->asEmployee($this->staff)->getJson(route('api.v1.purchases.options'))->assertOk()->assertJsonPath('can_submit', false);
        $this->asEmployee($this->staff)->getJson(route('api.v1.me'))->assertOk()->assertJsonPath('data.can_use_purchases', false);
        $this->asEmployee($this->head)->getJson(route('api.v1.me'))->assertOk()->assertJsonPath('data.can_use_purchases', true);

        $id = $this->asEmployee($this->head)->post(route('api.v1.purchases.store'), [
            'needed_date' => today()->addWeek()->toDateString(),
            'is_urgent' => '1',
            'purpose' => 'Kursi kerja operator yang patah',
            'delivery_location' => 'Lantai produksi',
            'extra_cost' => '50000',
            'lines' => [
                ['name' => 'Kursi kerja', 'category' => PurchaseCategory::OfficeEquipment->value, 'quantity' => '2', 'unit' => 'unit', 'unit_price' => '500000'],
            ],
            'photos' => [UploadedFile::fake()->image('kursi.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', PurchaseStatus::AwaitingDirector->value)
            ->assertJsonPath('data.total', 1_050_000)
            ->assertJsonPath('data.is_urgent', true)
            ->assertJsonPath('data.photo_count', 1)
            ->assertJsonPath('data.lines.0.name', 'Kursi kerja')
            ->assertJsonPath('data.can.cancel', true)
            ->json('data.id');

        $this->asEmployee($this->head)->getJson(route('api.v1.purchases.index'))->assertOk()->assertJsonPath('data.0.id', $id);
        $this->asEmployee($this->head)->getJson(route('api.v1.purchases.index', ['filter' => 'persetujuan']))->assertOk()->assertJsonCount(0, 'data');
        $this->asEmployee($this->staff)->getJson(route('api.v1.purchases.show', $id))->assertForbidden();

        $this->asEmployee($this->gm)->getJson(route('api.v1.purchases.index', ['filter' => 'persetujuan']))
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.can.decide', true);
        $this->asEmployee($this->gm)->postJson(route('api.v1.purchases.approve', $id), ['note' => 'Silakan'])
            ->assertOk()->assertJsonPath('data.status', PurchaseStatus::Approved->value)->assertJsonFragment(['action' => 'Disetujui GM/Direksi']);
        $this->asEmployee($this->head)->postJson(route('api.v1.purchases.cancel', $id), ['note' => 'Batal'])->assertUnprocessable();
    }

    private function employee(PositionLevel $level, Department $department, ?Employee $supervisor): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }

    private function asEmployee(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }
}
