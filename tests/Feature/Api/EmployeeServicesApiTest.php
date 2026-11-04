<?php

namespace Tests\Feature\Api;

use App\Enums\EmployeeLoanStatus;
use App\Enums\LoanStatus;
use App\Enums\PositionLevel;
use App\Enums\StationeryRequestStatus;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\Position;
use App\Models\User;
use App\Services\StationeryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kasbon, Bon ATK, dan Peminjaman Inventaris dari aplikasi Android.
 */
class EmployeeServicesApiTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Department $qc;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-02 09:00:00');
        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->branch = Branch::factory()->create();
        $this->qc = Department::factory()->create(['name' => 'QC']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_employee_requests_a_loan_and_a_director_decides_from_the_phone(): void
    {
        $staff = $this->employee(PositionLevel::Staff);
        $director = $this->employee(PositionLevel::GeneralManager);
        $director->user->assignRole(User::ROLE_DIRECTOR);

        $id = $this->asEmployee($staff)->postJson(route('api.v1.loans.store'), ['amount' => 1_500_000, 'installments' => 3, 'reason' => 'Biaya sekolah anak'])
            ->assertCreated()
            ->assertJsonPath('data.status', EmployeeLoanStatus::Pending->value)
            ->assertJsonPath('data.installment_amount', 500_000)
            ->assertJsonPath('data.can.cancel', true)
            ->assertJsonPath('data.can.decide', false)
            ->json('data.id');

        $this->asEmployee($staff)->postJson(route('api.v1.loans.store'), ['amount' => 500_000, 'installments' => 1, 'reason' => 'Lagi butuh'])->assertUnprocessable();
        $this->asEmployee($staff)->getJson(route('api.v1.loans.index', ['filter' => 'persetujuan']))->assertOk()->assertJsonCount(0, 'data');
        $this->asEmployee($staff)->postJson(route('api.v1.loans.approve', $id))->assertUnprocessable();

        $this->asEmployee($director)->getJson(route('api.v1.loans.options'))->assertOk()->assertJsonPath('is_director', true);
        $this->asEmployee($director)->getJson(route('api.v1.loans.index', ['filter' => 'persetujuan']))
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.can.decide', true);
        $this->asEmployee($director)->postJson(route('api.v1.loans.approve', $id), ['note' => 'Ok'])
            ->assertOk()->assertJsonPath('data.status', EmployeeLoanStatus::Active->value)->assertJsonPath('data.remaining_amount', 1_500_000);

        $this->asEmployee($staff)->getJson(route('api.v1.loans.index'))->assertOk()->assertJsonPath('data.0.can.cancel', false);
    }

    public function test_employee_orders_stationery_from_the_branch_catalog_and_cancels_it(): void
    {
        $staff = $this->employee(PositionLevel::Staff);
        $hrd = $this->employee(PositionLevel::Staff);
        $hrd->user->assignRole(User::ROLE_HRD);
        $service = app(StationeryService::class);
        $pen = $service->createItem(['code' => 'ATK-01', 'name' => 'Pulpen hitam', 'unit' => 'pcs', 'branch_id' => $this->branch->id], 20, $hrd->user);
        $service->createItem(['code' => 'ATK-09', 'name' => 'Spidol cabang lain', 'unit' => 'pcs', 'branch_id' => Branch::factory()->create()->id], 5, $hrd->user);

        $this->asEmployee($staff)->getJson(route('api.v1.stationery.options'))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.stock', 20);

        $id = $this->asEmployee($staff)->postJson(route('api.v1.stationery.store'), [
            'purpose' => 'Kebutuhan admin gudang',
            'lines' => [['stationery_item_id' => $pen->id, 'quantity' => 4]],
        ])->assertCreated()->assertJsonPath('data.lines.0.quantity', 4)->assertJsonPath('data.can.cancel', true)->json('data.id');

        $this->assertSame(16, $pen->refresh()->stock);
        $this->asEmployee($staff)->postJson(route('api.v1.stationery.store'), [
            'purpose' => 'Kebutuhan admin gudang',
            'lines' => [['stationery_item_id' => $pen->id, 'quantity' => 50]],
        ])->assertUnprocessable();

        $this->asEmployee($staff)->postJson(route('api.v1.stationery.cancel', $id))
            ->assertOk()->assertJsonPath('data.status', StationeryRequestStatus::Cancelled->value);
        $this->assertSame(20, $pen->refresh()->stock);
        $this->asEmployee($staff)->getJson(route('api.v1.stationery.index'))->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_inventory_loan_runs_from_request_to_return_on_the_phone(): void
    {
        $head = $this->employee(PositionLevel::Kepala, $this->qc);
        $manager = $this->employee(PositionLevel::Manager, $this->qc);
        $storekeeper = $this->employee(PositionLevel::Staff, $this->qc);
        $borrower = $this->employee(PositionLevel::Staff, Department::factory()->create());
        $laptop = InventoryItem::factory()->create(['department_id' => $this->qc->id, 'name' => 'Laptop QC', 'quantity' => 1]);

        $this->asEmployee($head)->getJson(route('api.v1.inventory-loans.options'))
            ->assertOk()->assertJsonPath('can_create', true)->assertJsonPath('items.0.id', $laptop->id)->assertJsonFragment(['id' => $manager->id]);
        $this->asEmployee($borrower)->getJson(route('api.v1.inventory-loans.options'))->assertOk()->assertJsonPath('can_create', false)->assertJsonPath('items', []);

        $id = $this->asEmployee($head)->postJson(route('api.v1.inventory-loans.store'), [
            'inventory_item_id' => $laptop->id, 'quantity' => 1,
            'borrower_employee_id' => $borrower->id, 'handover_employee_id' => $storekeeper->id, 'approver_employee_id' => $manager->id,
            'start_date' => '2026-11-02', 'due_date' => '2026-11-05', 'purpose' => 'Presentasi customer', 'location' => 'Kantor Jakarta',
        ])->assertCreated()->assertJsonPath('data.status', LoanStatus::Pending->value)->json('data.id');

        $this->asEmployee($manager)->getJson(route('api.v1.inventory-loans.index'))->assertOk()->assertJsonPath('data.0.can.decide', true);
        $this->asEmployee($manager)->postJson(route('api.v1.inventory-loans.approve', $id))->assertOk()->assertJsonPath('data.status', LoanStatus::Approved->value);

        $this->asEmployee($storekeeper)->postJson(route('api.v1.inventory-loans.hand-over', $id), ['note' => 'Lengkap'])->assertUnprocessable();
        $this->asEmployee($storekeeper)
            ->post(route('api.v1.inventory-loans.hand-over', $id), ['note' => 'Lengkap dengan charger', 'photos' => [UploadedFile::fake()->image('serah.jpg')]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', LoanStatus::AwaitingReceipt->value);

        $this->asEmployee($borrower)->getJson(route('api.v1.inventory-loans.show', $id))->assertOk()->assertJsonPath('data.can.confirm_receipt', true);
        $this->asEmployee($borrower)->postJson(route('api.v1.inventory-loans.confirm-receipt', $id))->assertOk()->assertJsonPath('data.status', LoanStatus::OnLoan->value);
        $this->asEmployee($borrower)->postJson(route('api.v1.inventory-loans.return', $id), ['condition' => 'baik', 'note' => 'Sudah kembali'])->assertUnprocessable();

        $this->asEmployee($storekeeper)
            ->post(route('api.v1.inventory-loans.return', $id), ['condition' => 'baik', 'note' => 'Kembali utuh', 'photos' => [UploadedFile::fake()->image('kembali.jpg')]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', LoanStatus::Returned->value)->assertJsonPath('data.photo_count', 2);
    }

    private function employee(PositionLevel $level, ?Department $department = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'branch_id' => $this->branch->id,
            'department_id' => ($department ?? $this->qc)->id,
            'position_id' => Position::factory()->level($level),
        ]);
    }

    private function asEmployee(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }
}
