<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\PositionLevel;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Reimbursements\Pages\CreateReimbursement;
use App\Filament\Resources\Reimbursements\Pages\ListReimbursements;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Reimbursement;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\ApprovalWorkflow;
use App\Services\ReimbursementService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReimbursementTest extends TestCase
{
    use RefreshDatabase;

    private ReimbursementService $service;

    private ApprovalWorkflow $workflow;

    private Department $sales;

    private Employee $director;

    private Employee $generalManager;

    private Employee $head;

    private Employee $salesman;

    private User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        Notification::fake();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->service = app(ReimbursementService::class);
        $this->workflow = app(ApprovalWorkflow::class);
        $this->sales = Department::factory()->create(['name' => 'Sales']);

        $this->director = $this->employee(PositionLevel::Director);
        $this->generalManager = $this->employee(PositionLevel::GeneralManager, $this->director);
        $this->head = $this->employee(PositionLevel::Kepala, $this->generalManager);
        $this->salesman = $this->employee(PositionLevel::Staff, $this->head);

        $this->financeUser = $this->employee(PositionLevel::Staff, $this->generalManager, Department::factory()->create(['name' => 'Finance']))->user;
        $this->financeUser->assignRole(User::ROLE_FINANCE);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_multi_item_claim_goes_to_supervisor_then_gm_and_waits_for_finance(): void
    {
        $claim = $this->submit($this->salesman);

        $this->assertSame('RB/202611/0001', $claim->code);
        $this->assertSame(175000, $claim->total_amount);
        $this->assertSame(2, $claim->items()->count());
        $this->assertSame(1, $claim->items()->first()->attachments()->count());
        $this->assertSame(['Atasan', 'GM/Direksi'], $claim->approvalSteps->pluck('label')->all());
        $this->assertSame([$this->head->id, $this->generalManager->id], $claim->approvalSteps->pluck('approver_employee_id')->all());

        $this->workflow->approve($claim->currentStep(), $this->head->user);
        $this->workflow->approve($claim->refresh()->currentStep(), $this->generalManager->user);

        $this->assertSame(RequestStatus::Approved, $claim->refresh()->status);
        $this->assertSame(PaymentStatus::Unpaid, $claim->payment_status);
        $this->assertFalse($this->workflow->canAct($claim->approvalSteps->first(), $this->financeUser), 'Finance bukan penyetuju.');
        Notification::assertSentTo($this->financeUser, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Reimbursement {$claim->code} siap dibayar");
    }

    public function test_supervisor_who_is_already_gm_approves_only_once(): void
    {
        $claim = $this->submit($this->head);

        $this->assertSame(['Atasan / GM/Direksi'], $claim->approvalSteps->pluck('label')->all());
    }

    public function test_each_item_needs_a_receipt_and_a_past_date(): void
    {
        $this->assertRefused(fn () => $this->service->submit($this->salesman, $this->salesman->user, 'Bensin', [
            ['expense_date' => '2026-11-03', 'description' => 'Bensin', 'amount' => 50000, 'receipts' => []],
        ]), 'Nota 1: lampirkan foto');

        $this->assertRefused(fn () => $this->service->submit($this->salesman, $this->salesman->user, 'Bensin', [
            ['expense_date' => '2026-11-03', 'description' => 'Bensin', 'amount' => 50000, 'receipts' => [UploadedFile::fake()->image('a.jpg')]],
            ['expense_date' => '2026-11-10', 'description' => 'Tol', 'amount' => 20000, 'receipts' => [UploadedFile::fake()->image('b.jpg')]],
        ]), 'Nota 2: tanggal nota');
    }

    public function test_only_finance_records_payment_and_never_for_own_or_unapproved_claims(): void
    {
        $claim = $this->approved($this->submit($this->salesman));
        $pending = $this->submit($this->salesman);

        $this->assertRefused(fn () => $this->service->markPaid(collect([$claim]), $this->head->user, CarbonImmutable::today(), 'transfer', 'TRF-001'), 'hanya dicatat oleh Finance');
        $this->assertRefused(fn () => $this->service->markPaid(collect([$claim, $pending]), $this->financeUser, CarbonImmutable::today(), 'transfer', 'TRF-001'), $pending->code);

        $this->service->markPaid(collect([$claim]), $this->financeUser, CarbonImmutable::today(), 'transfer', 'TRF-001');

        $this->assertSame(PaymentStatus::Paid, $claim->refresh()->payment_status);
        $this->assertSame('TRF-001', $claim->payment_reference);
        Notification::assertSentTo($this->salesman->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Reimbursement {$claim->code} sudah dibayar");

        $own = $this->approved($this->submit($this->financeUser->employee));
        $this->assertRefused(fn () => $this->service->markPaid(collect([$own]), $this->financeUser, CarbonImmutable::today(), 'tunai', 'KW-01'), 'Anda sendiri');
    }

    public function test_owner_cancels_only_while_pending(): void
    {
        $claim = $this->submit($this->salesman);
        $this->assertSame(RequestStatus::Cancelled, $this->service->cancel($claim, $this->salesman->user, 'Salah input')->status);

        $approved = $this->approved($this->submit($this->salesman));
        $this->assertRefused(fn () => $this->service->cancel($approved, $this->salesman->user, 'Batal'), 'masih menunggu');
    }

    /**
     * Tanpa waktu tiruan: unggahan sementara Livewire dianggap kedaluwarsa bila jam dimajukan.
     */
    public function test_panel_submission_bulk_payment_and_print_page(): void
    {
        CarbonImmutable::setTestNow();
        $this->actingAs($this->salesman->user);
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateReimbursement::class)
            ->fillForm([
                'purpose' => 'Parkir kunjungan',
                'items' => [['expense_date' => today()->toDateString(), 'description' => 'Parkir mall', 'amount' => 15000, 'receipts' => [UploadedFile::fake()->image('parkir.jpg')]]],
            ])
            ->assertSee('Rp 15.000')
            ->call('submit')
            ->assertHasNoFormErrors()
            ->assertNotified('Reimbursement RB/'.now()->format('Ym').'/0001 terkirim');

        $undoRepeaterFake();

        $claim = $this->approved(Reimbursement::firstOrFail());
        $receipt = $claim->items->first()->attachments->first();

        $this->actingAs($this->financeUser);
        Livewire::test(ListReimbursements::class)
            ->callTableBulkAction('bulkMarkPaid', [$claim], ['paid_on' => today()->toDateString(), 'payment_method' => 'transfer', 'payment_reference' => 'TRF-777'])
            ->assertNotified('1 reimbursement dicatat sudah dibayar');

        $this->assertSame(PaymentStatus::Paid, $claim->refresh()->payment_status);
        $this->get(route('reimbursements.print', $claim))->assertOk()->assertSee('Parkir mall')->assertSee('TRF-777');
        $this->get(route('attachments.show', $receipt))->assertOk();

        $stranger = $this->employee(PositionLevel::Staff, null, Department::factory()->create(['name' => 'Produksi']));
        $this->actingAs($stranger->user)->get(route('reimbursements.print', $claim))->assertForbidden();
        $this->get(route('attachments.show', $receipt))->assertForbidden();
    }

    public function test_salesman_submits_from_the_phone(): void
    {
        $this->salesman->user->device()->create(['device_id' => 'hp-sales']);

        $this->actingAs($this->salesman->user, 'sanctum')->withHeader('X-Device-Id', 'hp-sales')
            ->post(route('api.v1.reimbursements.store'), [
                'purpose' => 'Tol kunjungan',
                'items' => [['expense_date' => '2026-11-03', 'description' => 'Tol JORR', 'amount' => 21000, 'receipts' => [UploadedFile::fake()->image('tol.jpg')]]],
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.total_amount', 21000)
            ->assertJsonPath('data.items.0.receipt_count', 1);

        $this->getJson(route('api.v1.reimbursements.index'))->assertOk()->assertJsonCount(1, 'data');
    }

    private function submit(Employee $employee): Reimbursement
    {
        return $this->service->submit($employee, $employee->user, 'Kunjungan customer Bekasi', [
            ['expense_date' => '2026-11-03', 'description' => 'Bensin', 'amount' => 150000, 'receipts' => [UploadedFile::fake()->image('bensin.jpg')]],
            ['expense_date' => '2026-11-03', 'description' => 'Tol', 'amount' => 25000, 'receipts' => [UploadedFile::fake()->image('tol.jpg')]],
        ]);
    }

    private function approved(Reimbursement $claim): Reimbursement
    {
        while (($step = $claim->refresh()->currentStep()) !== null) {
            $this->workflow->approve($step, Employee::findOrFail($step->approver_employee_id)->user);
        }

        return $claim->refresh();
    }

    private function assertRefused(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Seharusnya ditolak: {$message}");
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function employee(PositionLevel $level, ?Employee $supervisor = null, ?Department $department = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => ($department ?? $this->sales)->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
