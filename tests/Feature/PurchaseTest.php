<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\PurchaseCategory;
use App\Enums\PurchaseStatus;
use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\PurchaseRequests\Pages\CreatePurchaseRequest;
use App\Filament\Resources\PurchaseRequests\Pages\ListPurchaseRequests;
use App\Filament\Resources\PurchaseRequests\Pages\ViewPurchaseRequest;
use App\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\PurchaseNeedsAction;
use App\Services\PurchaseService;
use App\Services\RepairTicketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private PurchaseService $service;

    private Employee $director;

    private Employee $gm;

    private Employee $manager;

    private Employee $head;

    private Employee $staff;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(PurchaseService::class);

        $department = Department::factory()->create(['name' => 'Produksi']);
        $this->director = $this->employee(PositionLevel::PresidentDirector, $department, null);
        $this->gm = $this->employee(PositionLevel::GeneralManager, $department, $this->director);
        $this->manager = $this->employee(PositionLevel::Manager, $department, $this->gm);
        $this->head = $this->employee(PositionLevel::Kepala, $department, $this->manager);
        $this->staff = $this->employee(PositionLevel::Staff, $department, $this->head);
        $this->staff->position->update(['name' => 'Admin Produksi', 'can_request_purchase' => true]);

        $this->hrd = $this->employee(PositionLevel::Staff, Department::factory()->create(), $this->gm)->user;
        $this->hrd->assignRole(User::ROLE_HRD);
    }

    public function test_full_flow_from_request_to_matched_invoice(): void
    {
        $purchase = $this->service->submit($this->purchaseData(), [], $this->staff->user);

        $this->assertStringStartsWith('PUR/', $purchase->code);
        $this->assertSame(PurchaseStatus::AwaitingSupervisor, $purchase->status);
        $this->assertSame(1_050_000, $purchase->total, '2 x 500.000 + ongkir 50.000');
        $this->assertTrue($purchase->supervisor->is($this->head));
        $this->assertTrue($purchase->finalApprover->is($this->gm), 'GM pertama di jalur atasan.');
        Notification::assertSentTo($this->head->user, PurchaseNeedsAction::class);

        $this->assertFalse($this->service->canDecide($purchase, $this->gm->user), 'GM menunggu atasan langsung dulu.');
        $this->service->approve($purchase, $this->head->user);
        $this->assertSame(PurchaseStatus::AwaitingDirector, $purchase->refresh()->status);
        Notification::assertSentTo($this->gm->user, PurchaseNeedsAction::class);

        $this->service->approve($purchase, $this->gm->user, 'Ok');
        $this->assertSame(PurchaseStatus::Approved, $purchase->refresh()->status);
        Notification::assertSentTo($this->hrd, PurchaseNeedsAction::class);

        $this->assertFalse($this->service->canProcess($purchase, $this->head->user, PurchaseStatus::Processing));
        $this->service->startProcessing($purchase, $this->hrd, 'Minta penawaran');

        $order = [
            'quotations' => [['supplier' => 'Toko A', 'amount' => 1_100_000], ['supplier' => 'Toko B', 'amount' => 980_000]],
            'supplier' => 'Toko A', 'order_number' => 'PO-001', 'actual_cost' => 1_100_000, 'selection_reason' => 'Paling cepat', 'note' => 'Dipesan',
        ];

        try {
            $this->service->order($purchase, $this->hrd, $order);
            $this->fail('Melebihi anggaran.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('melebihi anggaran', $exception->getMessage());
        }

        try {
            $this->service->order($purchase, $this->hrd, [...$order, 'supplier' => 'Toko B', 'actual_cost' => 950_000]);
            $this->fail('Biaya harus sama dengan penawaran.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('salah satu penawaran', $exception->getMessage());
        }

        $this->service->order($purchase, $this->hrd, [...$order, 'supplier' => 'toko b', 'actual_cost' => '980000', 'selection_reason' => 'Termurah, garansi resmi']);
        $this->assertSame(PurchaseStatus::Ordered, $purchase->refresh()->status);
        $this->assertSame(980_000, $purchase->actual_cost);

        $this->service->receive($purchase, $this->hrd, 'Pak Satpam', today()->toDateString(), 'Lengkap');

        try {
            $this->service->complete($purchase->refresh(), $this->hrd, 'INV-77', 1_000_000, '', []);
            $this->fail('Invoice harus sama dengan PO.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('harus sama dengan PO', $exception->getMessage());
        }

        $this->service->complete($purchase->refresh(), $this->hrd, 'INV-77', 980_000, '', []);

        $this->assertSame(PurchaseStatus::Completed, $purchase->refresh()->status);
        $this->assertSame(
            ['Diajukan', 'Disetujui Kepala', 'Disetujui GM/Direksi', 'Diproses', 'Dipesan', 'Barang diterima lengkap', 'Selesai, invoice cocok dengan PO'],
            $purchase->events()->reorder('id')->pluck('action')->all(),
        );
    }

    public function test_a_manager_reporting_to_the_gm_goes_straight_to_the_gm_and_can_be_rejected(): void
    {
        $purchase = $this->service->submit($this->purchaseData(), [], $this->manager->user);

        $this->assertSame(PurchaseStatus::AwaitingDirector, $purchase->status, 'Atasan langsung sudah GM, tidak perlu dua kali.');
        $this->assertFalse($this->service->canDecide($purchase, $this->manager->user), 'Pemohon tidak menyetujui sendiri.');
        $this->assertTrue($this->service->canDecide($purchase, $this->director->user), 'President Director selalu boleh memutuskan.');

        $this->service->reject($purchase, $this->gm->user, 'Pakai stok yang ada');

        $this->assertSame(PurchaseStatus::Rejected, $purchase->refresh()->status);
        Notification::assertSentTo($this->manager->user, PurchaseNeedsAction::class, fn (PurchaseNeedsAction $notification): bool => $notification->message === 'ditolak');
    }

    public function test_requester_can_cancel_only_before_approval_and_needs_a_supervisor(): void
    {
        $purchase = $this->service->submit($this->purchaseData(), [], $this->staff->user);
        $this->service->cancel($purchase, $this->staff->user, 'Tidak jadi');
        $this->assertSame(PurchaseStatus::Cancelled, $purchase->refresh()->status);

        $loner = $this->employee(PositionLevel::Kepala, Department::factory()->create(), null);

        $this->expectExceptionMessage('Belum ada Kepala/Manager di atas Anda');
        $this->service->submit($this->purchaseData(), [], $loner->user);
    }

    public function test_procurement_repair_tickets_wait_for_the_purchased_goods(): void
    {
        $technician = $this->employee(PositionLevel::Staff, Department::factory()->create(), $this->gm);
        $technician->user->assignRole(User::ROLE_MAINTENANCE);
        $repairs = app(RepairTicketService::class);

        $ticket = $repairs->submit([
            'asset_type' => RepairAssetType::Machine->value, 'asset_name' => 'Pompa air', 'asset_code' => 'PMP-01', 'location' => 'Gudang',
            'incident_date' => today()->toDateString(), 'priority' => RepairPriority::High->value, 'asset_condition' => RepairAssetCondition::Unusable->value,
            'description' => 'Pompa terbakar, tidak bisa menyala.', 'impact' => 'Air produksi mati', 'contact' => 'Ext. 1',
        ], [], $this->head->user);
        $repairs->assess($ticket, $technician->user, [
            'method' => RepairMethod::Procurement->value, 'diagnosis' => 'Gulungan motor terbakar total.', 'plan' => 'Beli pompa baru lalu pasang.',
            'pic_employee_id' => $technician->id, 'target_date' => today()->addWeek()->toDateString(),
        ]);
        $this->assertSame(RepairTicketStatus::AwaitingProcurement, $ticket->refresh()->status);

        $purchase = $this->service->submit($this->purchaseData(['repair_ticket_id' => $ticket->id]), [], $this->head->user);
        $this->assertTrue($purchase->repairTicket->is($ticket));
        $this->assertSame('Diteruskan ke Purchase', $ticket->events()->value('action'));
        $this->assertTrue($technician->user->can('view', $purchase), 'Teknisi melihat purchase untuk tiketnya.');

        try {
            $this->service->submit($this->purchaseData(['repair_ticket_id' => $ticket->id]), [], $this->head->user);
            $this->fail('Satu tiket satu purchase aktif.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('sudah punya purchase', $exception->getMessage());
        }

        $complete = fn () => $repairs->complete($ticket->refresh(), $technician->user, ['work_done' => 'Memasang pompa baru', 'test_result' => 'Pompa menyala normal 1 jam'], []);

        try {
            $complete();
            $this->fail('Barang belum diterima.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('barangnya sudah diterima', $exception->getMessage());
        }

        $this->service->approve($purchase, $this->manager->user);
        $this->service->approve($purchase->refresh(), $this->gm->user);
        $this->service->startProcessing($purchase->refresh(), $this->hrd, 'Proses');
        $this->service->order($purchase->refresh(), $this->hrd, [
            'quotations' => [['supplier' => 'Toko Pompa', 'amount' => 900_000]], 'supplier' => 'Toko Pompa', 'order_number' => 'PO-9',
            'actual_cost' => 900_000, 'selection_reason' => 'Satu-satunya stok', 'note' => '-',
        ]);
        $this->service->receive($purchase->refresh(), $this->hrd, 'Gudang', today()->toDateString(), 'Lengkap');
        Notification::assertSentTo($technician->user, PurchaseNeedsAction::class);

        $complete();
        $this->assertSame(RepairTicketStatus::AwaitingVerification, $ticket->refresh()->status);
    }

    public function test_staff_see_only_their_own_purchases(): void
    {
        $this->service->submit($this->purchaseData(), [], $this->manager->user);
        $mine = $this->service->submit($this->purchaseData(), [], $this->staff->user);

        $this->actingAs($this->staff->user);
        $this->assertSame([$mine->id], PurchaseRequestResource::getEloquentQuery()->pluck('id')->all());

        $this->actingAs($this->hrd);
        $this->assertSame(2, PurchaseRequestResource::getEloquentQuery()->count());

        $this->actingAs($this->head->user);
        $this->assertSame('1', PurchaseRequestResource::getNavigationBadge());
    }

    public function test_web_pages_submit_approve_and_process(): void
    {
        $this->actingAs($this->manager->user);
        Livewire::test(ListPurchaseRequests::class)
            ->assertActionHasUrl('create', PurchaseRequestResource::getUrl('create'));

        $this->get(PurchaseRequestResource::getUrl('create'))
            ->assertOk()
            ->assertSee('Barang yang dibeli');

        Livewire::test(CreatePurchaseRequest::class)
            ->fillForm($this->purchaseData())
            ->call('submit')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $purchase = PurchaseRequest::query()->sole();
        $this->assertCount(1, $purchase->lines);

        $this->actingAs($this->gm->user);
        Livewire::test(ViewPurchaseRequest::class, ['record' => $purchase->getRouteKey()])
            ->assertSee('Kursi kerja')
            ->callAction('approve', data: ['note' => null])
            ->assertHasNoActionErrors();

        $this->actingAs($this->hrd);
        Livewire::test(ViewPurchaseRequest::class, ['record' => $purchase->getRouteKey()])
            ->assertActionHidden('approve')
            ->callAction('startProcessing', data: ['note' => 'Cari penawaran'])
            ->assertHasNoActionErrors()
            ->callAction('order', data: [
                'quotations' => [['supplier' => 'Toko Mebel', 'amount' => 1_000_000]], 'supplier' => 'Toko Mebel', 'order_number' => 'PO-1',
                'actual_cost' => 1_000_000, 'selection_reason' => 'Harga sesuai', 'note' => 'Dipesan',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(PurchaseStatus::Ordered, $purchase->refresh()->status);
    }

    public function test_only_heads_and_allowed_departments_or_positions_can_submit(): void
    {
        $plainStaff = $this->employee(PositionLevel::Staff, $this->head->department, $this->head);
        $this->assertFalse(PurchaseService::canSubmit($plainStaff->user));
        $this->assertTrue(PurchaseService::canSubmit($this->head->user));
        $this->assertTrue(PurchaseService::canSubmit($this->staff->user), 'Jabatan Admin Produksi dicentang HRD.');

        $it = Department::factory()->create(['name' => 'IT', 'can_request_purchase' => true]);
        $itStaff = $this->employee(PositionLevel::Staff, $it, $this->gm);
        $this->assertTrue(PurchaseService::canSubmit($itStaff->user));

        try {
            $this->service->submit($this->purchaseData(), [], $plainStaff->user);
            $this->fail('Staf biasa seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Kepala ke atas', $exception->getMessage());
        }
    }

    public function test_first_approval_goes_to_the_nearest_head_skipping_staff_coordinators(): void
    {
        $coordinator = $this->employee(PositionLevel::Staff, $this->head->department, $this->head);
        $admin = $this->employee(PositionLevel::Staff, $this->head->department, $coordinator);
        $admin->position->update(['can_request_purchase' => true]);

        $purchase = $this->service->submit($this->purchaseData(), [], $admin->user);

        $this->assertTrue($purchase->supervisor->is($this->head), 'Koordinator setingkat Staff dilewati, langsung Kepala.');
        $this->assertTrue($purchase->finalApprover->is($this->gm));
        $this->assertSame(PurchaseStatus::AwaitingSupervisor, $purchase->status);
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

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function purchaseData(array $override = []): array
    {
        return [
            'needed_date' => today()->addWeek()->toDateString(),
            'purpose' => 'Kursi kerja operator yang patah',
            'delivery_location' => 'Lantai produksi',
            'extra_cost' => 50_000,
            'lines' => [['name' => 'Kursi kerja', 'category' => PurchaseCategory::OfficeEquipment->value, 'quantity' => 2, 'unit' => 'unit', 'unit_price' => 500_000]],
            ...$override,
        ];
    }
}
