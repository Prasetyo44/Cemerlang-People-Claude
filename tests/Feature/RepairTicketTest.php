<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\RepairTickets\Pages\ListRepairTickets;
use App\Filament\Resources\RepairTickets\Pages\ViewRepairTicket;
use App\Filament\Resources\RepairTickets\RepairTicketResource;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\RepairTicket;
use App\Models\User;
use App\Notifications\RepairTicketNeedsAction;
use App\Services\RepairTicketService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RepairTicketTest extends TestCase
{
    use RefreshDatabase;

    private RepairTicketService $service;

    private Employee $head;

    private Employee $staff;

    private Employee $technician;

    private Employee $otherTechnician;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(RepairTicketService::class);

        $production = Department::factory()->create(['name' => 'Produksi']);
        $maintenance = Department::factory()->create(['name' => 'Maintenance']);
        $this->head = $this->employee(PositionLevel::Kepala, $production);
        $this->staff = $this->employee(PositionLevel::Staff, $production);
        $this->technician = $this->employee(PositionLevel::Staff, $maintenance);
        $this->technician->user->assignRole(User::ROLE_MAINTENANCE);
        $this->otherTechnician = $this->employee(PositionLevel::Staff, $maintenance);
        $this->otherTechnician->user->assignRole(User::ROLE_MAINTENANCE);
    }

    public function test_full_flow_from_report_to_verified_repair(): void
    {
        $ticket = $this->service->submit($this->ticketData(), [UploadedFile::fake()->image('rusak.jpg')], $this->head->user);

        $this->assertStringStartsWith('TKT/', $ticket->code);
        $this->assertSame(RepairTicketStatus::New, $ticket->status);
        $this->assertSame($this->head->department_id, $ticket->department_id);
        $this->assertCount(1, $ticket->attachments);
        Notification::assertSentTo([$this->technician->user, $this->otherTechnician->user], RepairTicketNeedsAction::class);

        $this->service->assess($ticket, $this->technician->user, $this->assessment(['pic_employee_id' => $this->otherTechnician->id]));
        $this->assertSame(RepairTicketStatus::InProgress, $ticket->refresh()->status);
        Notification::assertSentTo($this->otherTechnician->user, RepairTicketNeedsAction::class, fn (RepairTicketNeedsAction $notification): bool => str_contains($notification->message, 'PIC'));

        try {
            $this->service->addProgress($ticket, $this->technician->user, 'Saya bantu cek');
            $this->fail('Hanya PIC yang mencatat pengerjaan.');
        } catch (BusinessRuleException) {
        }

        $this->service->addProgress($ticket, $this->otherTechnician->user, 'Bearing dipesan');
        $this->service->complete($ticket, $this->otherTechnician->user, ['work_done' => 'Mengganti bearing motor mixer', 'test_result' => 'Mixer berputar stabil 30 menit', 'actual_cost' => '450000'], []);

        $this->assertSame(RepairTicketStatus::AwaitingVerification, $ticket->refresh()->status);
        $this->assertSame(450_000, $ticket->actual_cost);
        Notification::assertSentTo($this->head->user, RepairTicketNeedsAction::class);

        $this->assertFalse($this->service->canVerify($ticket, $this->staff->user), 'Hanya pemohon yang memverifikasi.');
        $this->service->verify($ticket, $this->head->user, false, 'Masih berisik saat beban penuh');
        $this->assertSame(RepairTicketStatus::InProgress, $ticket->refresh()->status);
        $this->assertNull($ticket->completed_at);

        $this->service->complete($ticket, $this->otherTechnician->user, ['work_done' => 'Menyetel ulang dudukan motor', 'test_result' => 'Uji beban penuh 1 jam normal'], []);
        $this->service->verify($ticket->refresh(), $this->head->user, true, 'Sudah normal, terima kasih');

        $ticket->refresh();
        $this->assertSame(RepairTicketStatus::Done, $ticket->status);
        $this->assertNotNull($ticket->closed_at);
        $this->assertSame(
            ['Diajukan', 'Keputusan: Perbaiki sendiri', 'Perkembangan pekerjaan', 'Pekerjaan selesai, menunggu verifikasi pemohon', 'Dikembalikan ke Maintenance', 'Pekerjaan selesai, menunggu verifikasi pemohon', 'Hasil diterima, tiket selesai'],
            $ticket->events()->reorder('id')->pluck('action')->all(),
        );
    }

    public function test_only_heads_and_above_can_report_and_the_requester_cannot_be_the_pic(): void
    {
        $this->assertFalse(RepairTicketService::canSubmit($this->staff->user));

        try {
            $this->service->submit($this->ticketData(), [], $this->staff->user);
            $this->fail('Staf biasa melapor lewat Kepala.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Kepala/Manager', $exception->getMessage());
        }

        $ticket = $this->service->submit($this->ticketData(), [], $this->technician->user);

        $this->expectExceptionMessage('selain pemohon');
        $this->service->assess($ticket, $this->otherTechnician->user, $this->assessment(['pic_employee_id' => $this->technician->id]));
    }

    public function test_vendor_repairs_need_vendor_details_and_non_technicians_cannot_assess(): void
    {
        $ticket = $this->service->submit($this->ticketData(), [], $this->head->user);

        $this->assertFalse($this->service->canAssess($ticket, $this->head->user));

        try {
            $this->service->assess($ticket, $this->technician->user, $this->assessment(['method' => RepairMethod::Vendor->value]));
            $this->fail('Vendor wajib diisi.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('vendor', $exception->getMessage());
        }

        $this->service->assess($ticket, $this->technician->user, $this->assessment([
            'method' => RepairMethod::Vendor->value, 'vendor' => 'Bengkel Dinamo Jaya', 'vendor_contact' => '0812-0000-1111', 'vendor_handover' => 'SJ-0912',
        ]));

        $this->assertSame(RepairTicketStatus::AtVendor, $ticket->refresh()->status);
        $this->assertSame('Bengkel Dinamo Jaya', $ticket->vendor);
    }

    public function test_requester_can_cancel_only_new_tickets(): void
    {
        $ticket = $this->service->submit($this->ticketData(), [], $this->head->user);

        $this->assertFalse($this->service->canCancel($ticket, $this->technician->user));
        $this->service->assess($ticket, $this->technician->user, $this->assessment());
        $this->assertFalse($this->service->canCancel($ticket->refresh(), $this->head->user), 'Sudah ditangani Maintenance.');

        $second = $this->service->submit($this->ticketData(), [], $this->head->user);
        $this->service->cancel($second, $this->head->user, 'Ternyata hanya kabel lepas');

        $this->assertSame(RepairTicketStatus::Cancelled, $second->refresh()->status);
        $this->assertSame('TKT/'.now()->format('Ym').'/0002', $second->code);
    }

    public function test_staff_only_see_their_own_department_tickets_through_their_head(): void
    {
        $ticket = $this->service->submit($this->ticketData(), [], $this->head->user);
        $outsider = $this->employee(PositionLevel::Kepala, Department::factory()->create());

        $this->assertTrue($this->technician->user->can('view', $ticket));
        $this->assertFalse($this->staff->user->can('view', $ticket), 'Staf tidak melihat tiket departemen.');
        $this->assertFalse($outsider->user->can('view', $ticket));

        $this->actingAs($outsider->user);
        $this->assertSame(0, RepairTicketResource::getEloquentQuery()->count());

        $this->actingAs($this->technician->user);
        $this->assertSame('1', RepairTicketResource::getNavigationBadge());
    }

    public function test_web_pages_submit_assess_and_verify(): void
    {
        $this->actingAs($this->head->user);

        Livewire::test(ListRepairTickets::class)
            ->assertActionVisible('create')
            ->callAction('create', data: [...$this->ticketData(), 'photos' => [UploadedFile::fake()->image('a.jpg')]])
            ->assertHasNoActionErrors();

        $ticket = RepairTicket::query()->sole();
        $this->assertCount(1, $ticket->attachments);

        Livewire::test(ViewRepairTicket::class, ['record' => $ticket->getRouteKey()])
            ->assertActionHidden('assess')
            ->assertActionVisible('cancel')
            ->assertSee('Mixer tinta');

        $this->actingAs($this->technician->user);
        Livewire::test(ViewRepairTicket::class, ['record' => $ticket->getRouteKey()])
            ->callAction('assess', data: $this->assessment())
            ->assertHasNoActionErrors()
            ->callAction('complete', data: ['work_done' => 'Mengganti bearing motor', 'test_result' => 'Normal setelah uji 30 menit', 'actual_cost' => 0])
            ->assertHasNoActionErrors();

        $this->actingAs($this->head->user);
        Livewire::test(ViewRepairTicket::class, ['record' => $ticket->getRouteKey()])
            ->callAction('verify', data: ['result' => 'accept', 'note' => 'Sudah normal'])
            ->assertHasNoActionErrors();

        $this->assertSame(RepairTicketStatus::Done, $ticket->refresh()->status);
    }

    private function employee(PositionLevel $level, Department $department): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketData(): array
    {
        return [
            'asset_type' => RepairAssetType::Machine->value,
            'asset_name' => 'Mixer tinta 200 L',
            'asset_code' => 'MSN-03',
            'location' => 'Lantai produksi',
            'incident_date' => today()->toDateString(),
            'priority' => RepairPriority::High->value,
            'asset_condition' => RepairAssetCondition::Limited->value,
            'description' => 'Motor berbunyi keras dan putaran tidak stabil.',
            'impact' => 'Produksi tertunda',
            'contact' => 'Ext. 214',
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function assessment(array $override = []): array
    {
        return [
            'method' => RepairMethod::InHouse->value,
            'diagnosis' => 'Bearing motor aus dan kering.',
            'plan' => 'Ganti bearing lalu uji putaran.',
            'pic_employee_id' => $this->technician->id,
            'target_date' => today()->addDays(2)->toDateString(),
            'estimated_cost' => 500_000,
            ...$override,
        ];
    }
}
