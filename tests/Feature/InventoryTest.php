<?php

namespace Tests\Feature;

use App\Enums\InventoryCondition;
use App\Enums\InventoryStatus;
use App\Enums\LoanStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\InventoryItems\InventoryItemResource;
use App\Filament\Resources\InventoryItems\Pages\ManageInventoryItems;
use App\Filament\Resources\InventoryLoans\InventoryLoanResource;
use App\Filament\Resources\InventoryLoans\Pages\ListInventoryLoans;
use App\Filament\Resources\InventoryLoans\Pages\ViewInventoryLoan;
use App\Models\Department;
use App\Models\Employee;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\Position;
use App\Models\User;
use App\Notifications\InventoryLoanNeedsAction;
use App\Services\InventoryLoanService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private InventoryLoanService $service;

    private Department $qc;

    private Employee $head;

    private Employee $manager;

    private Employee $storekeeper;

    private Employee $borrower;

    private Employee $otherManager;

    private InventoryItem $laptop;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(InventoryLoanService::class);

        $this->qc = Department::factory()->create(['name' => 'QC']);
        $this->head = $this->employee(PositionLevel::Kepala, $this->qc);
        $this->manager = $this->employee(PositionLevel::Manager, $this->qc);
        $this->storekeeper = $this->employee(PositionLevel::Staff, $this->qc);
        $this->borrower = $this->employee(PositionLevel::Staff, Department::factory()->create(['name' => 'Sales']));
        $this->otherManager = $this->employee(PositionLevel::Manager, $this->borrower->department);

        $this->laptop = InventoryItem::factory()->create(['department_id' => $this->qc->id, 'name' => 'Laptop QC', 'quantity' => 2]);
    }

    public function test_full_loan_flow_from_request_to_return(): void
    {
        $loan = $this->service->create($this->loanData(['quantity' => 2]), $this->head->user);

        $this->assertSame(LoanStatus::Pending, $loan->status);
        $this->assertStringStartsWith('PIN/', $loan->code);
        Notification::assertSentTo($this->manager->user, InventoryLoanNeedsAction::class);

        $this->service->approve($loan, $this->manager->user, 'Silakan');
        $this->assertSame(0, $this->laptop->availableQuantity(), 'Stok dipesan begitu disetujui.');
        Notification::assertSentTo($this->storekeeper->user, InventoryLoanNeedsAction::class);

        $this->service->handOver($loan->refresh(), $this->storekeeper->user, 'Mulus, lengkap charger', [UploadedFile::fake()->image('serah.jpg')]);
        $this->assertSame(LoanStatus::AwaitingReceipt, $loan->refresh()->status);
        Notification::assertSentTo($this->borrower->user, InventoryLoanNeedsAction::class);

        $this->service->confirmReceipt($loan, $this->borrower->user);
        $this->assertSame(LoanStatus::OnLoan, $loan->refresh()->status);
        $this->assertSame(InventoryLoan::RECEIPT_BY_BORROWER, $loan->receipt_method);

        try {
            $this->service->receiveReturn($loan, $this->borrower->user, InventoryCondition::Good, 'Saya kembalikan', [UploadedFile::fake()->image('a.jpg')]);
            $this->fail('Peminjam tidak boleh memeriksa pengembaliannya sendiri.');
        } catch (BusinessRuleException) {
        }

        $this->service->receiveReturn($loan, $this->storekeeper->user, InventoryCondition::Good, 'Kembali lengkap', [UploadedFile::fake()->image('kembali.jpg')]);

        $this->assertSame(LoanStatus::Returned, $loan->refresh()->status);
        $this->assertSame(2, $this->laptop->availableQuantity());
        $this->assertCount(2, $loan->attachments);
    }

    public function test_people_in_the_loan_must_be_different_and_approver_must_fit(): void
    {
        foreach ([
            [['handover_employee_id' => $this->borrower->id], 'departemen pemilik'],
            [['borrower_employee_id' => $this->storekeeper->id], 'berbeda'],
            [['approver_employee_id' => $this->head->id], 'Manager, GM, atau Direksi'],
            [['approver_employee_id' => $this->otherManager->id], 'lintas departemen'],
            [['quantity' => 3], 'Tersedia 2'],
        ] as [$override, $message]) {
            try {
                $this->service->create($this->loanData($override), $this->head->user);
                $this->fail("Seharusnya ditolak: {$message}");
            } catch (BusinessRuleException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }

        $this->expectException(BusinessRuleException::class);
        $this->service->create($this->loanData(), $this->storekeeper->user);
    }

    public function test_broken_return_marks_the_item_for_repair_and_blocks_new_loans(): void
    {
        $loan = $this->service->create($this->loanData(), $this->head->user);
        $this->service->approve($loan, $this->manager->user);
        $this->service->handOver($loan->refresh(), $this->storekeeper->user, 'Baik', [UploadedFile::fake()->image('a.jpg')]);
        $this->service->recordPhysicalReceipt($loan->refresh(), $this->storekeeper->user, 'TTD di form kertas', [UploadedFile::fake()->image('ttd.jpg')]);

        $this->service->receiveReturn($loan->refresh(), $this->head->user, InventoryCondition::NeedsRepair, 'Engsel layar retak', [UploadedFile::fake()->image('b.jpg')]);

        $this->laptop->refresh();
        $this->assertSame(InventoryCondition::NeedsRepair, $this->laptop->condition);
        $this->assertSame(InventoryStatus::InRepair, $this->laptop->status);
        $this->assertStringContainsString('Engsel layar retak', $this->laptop->notes);

        $this->expectExceptionMessage('tidak bisa dipinjam');
        $this->service->create($this->loanData(), $this->head->user);
    }

    public function test_staff_only_see_their_department_but_borrowers_see_their_loan(): void
    {
        $loan = $this->service->create($this->loanData(), $this->head->user);

        $this->actingAs($this->borrower->user);
        Livewire::test(ManageInventoryItems::class)->assertCanNotSeeTableRecords([$this->laptop]);
        Livewire::test(ListInventoryLoans::class)->assertCanSeeTableRecords([$loan])->assertActionHidden('create');

        $this->actingAs($this->storekeeper->user);
        Livewire::test(ManageInventoryItems::class)->assertCanSeeTableRecords([$this->laptop])->assertActionHidden('create');
    }

    public function test_borrower_from_another_department_sees_item_name_without_a_broken_link(): void
    {
        $loan = $this->service->create($this->loanData(), $this->head->user);
        $itemUrl = InventoryItemResource::getUrl('view', ['record' => $this->laptop]);

        $this->actingAs($this->borrower->user);
        $this->get(InventoryLoanResource::getUrl('view', ['record' => $loan]))
            ->assertOk()
            ->assertSee('Laptop QC')
            ->assertDontSee($itemUrl, escape: false);

        $this->actingAs($this->storekeeper->user);
        $this->get(InventoryLoanResource::getUrl('view', ['record' => $loan]))
            ->assertOk()
            ->assertSee($itemUrl, escape: false);
    }

    public function test_department_head_records_items_and_approver_acts_from_the_panel(): void
    {
        $this->actingAs($this->head->user);

        $data = [
            'name' => 'Spektrofotometer', 'category' => 'peralatan_lab', 'department_id' => $this->borrower->department_id,
            'quantity' => 1, 'unit' => 'unit', 'location' => 'Lab QC', 'custodian' => 'Rina', 'condition' => 'baik', 'status' => 'digunakan',
        ];

        Livewire::test(ManageInventoryItems::class)
            ->callAction('create', data: $data)
            ->assertHasActionErrors(['department_id']);

        Livewire::test(ManageInventoryItems::class)
            ->callAction('create', data: [...$data, 'department_id' => $this->qc->id])
            ->assertHasNoActionErrors();

        $item = InventoryItem::query()->where('name', 'Spektrofotometer')->sole();
        $this->assertSame('INV-', substr($item->code, 0, 4));

        Livewire::test(ListInventoryLoans::class)
            ->callAction('create', data: [...$this->loanData(), 'inventory_item_id' => $item->id])
            ->assertHasNoActionErrors();

        $loan = InventoryLoan::query()->where('inventory_item_id', $item->id)->sole();

        $this->actingAs($this->manager->user);
        Livewire::test(ViewInventoryLoan::class, ['record' => $loan->getRouteKey()])
            ->assertActionVisible('approve')
            ->assertActionHidden('handOver')
            ->callAction('approve', data: ['note' => null]);

        $this->assertSame(LoanStatus::Approved, $loan->refresh()->status);
    }

    public function test_item_with_an_open_loan_cannot_be_archived(): void
    {
        $this->service->create($this->loanData(), $this->head->user);
        $this->actingAs($this->head->user);

        Livewire::test(ManageInventoryItems::class)
            ->callTableAction('archive', $this->laptop, data: ['reason' => 'Rusak total'])
            ->assertNotified('Selesaikan atau batalkan peminjaman barang ini dulu');

        $this->assertSame(InventoryStatus::Spare, $this->laptop->refresh()->status);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function loanData(array $override = []): array
    {
        return [
            'inventory_item_id' => $this->laptop->id,
            'quantity' => 1,
            'borrower_employee_id' => $this->borrower->id,
            'handover_employee_id' => $this->storekeeper->id,
            'approver_employee_id' => $this->manager->id,
            'start_date' => today()->toDateString(),
            'due_date' => today()->addDays(3)->toDateString(),
            'purpose' => 'Presentasi customer',
            'location' => 'Kantor customer',
            ...$override,
        ];
    }

    private function employee(PositionLevel $level, Department $department): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
        ]);
    }
}
