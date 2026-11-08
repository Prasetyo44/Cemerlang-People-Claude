<?php

namespace Tests\Feature;

use App\Enums\ExitStatus;
use App\Enums\LoanStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeExits\Pages\ListEmployeeExits;
use App\Filament\Resources\EmployeeExits\Pages\ViewEmployeeExit;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\EmployeeLoan;
use App\Models\InventoryItem;
use App\Models\InventoryLoan;
use App\Models\LeaveBalance;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmployeeExitService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeExitTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeExitService $service;

    private User $hrd;

    private User $director;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->service = app(EmployeeExitService::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->director = User::factory()->create();
        $this->director->assignRole(User::ROLE_DIRECTOR);
        $supervisor = Employee::factory()->create(['user_id' => User::factory()]);
        $this->employee = Employee::factory()->create(['user_id' => User::factory(), 'name' => 'Agus Salim', 'supervisor_id' => $supervisor->id]);
        $this->employee->user->assignRole(User::ROLE_EMPLOYEE);
    }

    public function test_resignation_needs_notice_and_reaches_hrd_and_supervisor(): void
    {
        try {
            $this->service->submitResignation($this->employee->user, today()->addDays(10)->toDateString(), 'Pindah ke luar kota');
            $this->fail('Kurang dari 30 hari ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('paling lambat 30 hari', $exception->getMessage());
        }

        $exit = $this->service->submitResignation($this->employee->user, today()->addDays(30)->toDateString(), 'Pindah ke luar kota');
        $this->assertSame(ExitStatus::Submitted, $exit->status);
        $this->assertStringStartsWith('KK/', $exit->code);
        $this->assertTrue($this->hrd->notifications()->exists());
        $this->assertTrue($this->employee->supervisor->user->notifications()->exists());

        $this->expectExceptionMessage('sudah punya pengajuan');
        $this->service->submitResignation($this->employee->user, today()->addDays(40)->toDateString(), 'Ajukan lagi');
    }

    public function test_hrd_processes_checklist_inventory_loan_and_leave_then_account_is_closed(): void
    {
        Setting::put('offboarding.resign_notice_days', 0);
        $exit = $this->service->submitResignation($this->employee->user, today()->toDateString(), 'Melanjutkan kuliah');
        $this->service->approve($exit, $this->hrd, 'Terima kasih atas kerja samanya');
        $this->assertSame(ExitStatus::Processing, $exit->refresh()->status);
        $this->assertCount(6, $exit->checklistItems());

        $item = InventoryItem::factory()->create(['name' => 'Laptop Lenovo']);
        $loan = InventoryLoan::query()->create([
            'code' => 'PIN/1', 'inventory_item_id' => $item->id, 'quantity' => 1, 'borrower_employee_id' => $this->employee->id, 'handover_employee_id' => $this->employee->supervisor_id, 'approver_employee_id' => $this->employee->supervisor_id,
            'start_date' => today()->subMonth(), 'due_date' => today()->addMonth(), 'purpose' => 'Kerja', 'location' => 'Kantor', 'status' => LoanStatus::OnLoan,
        ]);
        EmployeeLoan::factory()->active()->create(['employee_id' => $this->employee->id, 'amount' => 2_000_000]);
        LeaveBalance::query()->create(['employee_id' => $this->employee->id, 'year' => today()->year, 'entitled_days' => 12, 'used_days' => 4]);
        $this->employee->user->createToken('hp');

        $clearance = $this->service->clearance($exit);
        $this->assertSame(['Laptop Lenovo'], $clearance['inventory']->map(fn (InventoryLoan $loan) => $loan->item->name)->all());
        $this->assertSame(2_000_000, $clearance['loan_remaining']);
        $this->assertSame(8.0, $clearance['leave_remaining']);

        try {
            $this->service->complete($exit, $this->hrd);
            $this->fail('Laptop belum kembali.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Laptop Lenovo', $exception->getMessage());
        }

        $loan->update(['status' => LoanStatus::Returned]);

        try {
            $this->service->complete($exit->refresh(), $this->hrd);
            $this->fail('Daftar pengembalian belum dicentang.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('6 hal', $exception->getMessage());
        }

        $this->service->saveChecklist($exit, $this->hrd, array_fill(0, 6, true), 'Semua beres');
        $this->service->complete($exit->refresh(), $this->hrd);

        $this->employee->refresh();
        $this->assertSame(today()->toDateString(), $this->employee->resign_date->toDateString());
        $this->assertFalse($this->employee->is_active);
        $this->assertFalse($this->employee->user->is_active);
        $this->assertSame(0, $this->employee->user->tokens()->count());
        $this->assertStringContainsString('Sisa cuti 8 hari', $this->director->notifications()->sole()->data['body']);
        $this->assertStringContainsString('Rp2.000.000', $this->director->notifications()->sole()->data['body']);

        $letter = $this->service->issueExperienceLetter($exit->refresh(), $this->hrd);
        $this->assertStringContainsString('atas permintaan sendiri', $letter->subject);
    }

    public function test_future_last_day_is_closed_by_the_nightly_job(): void
    {
        $exit = $this->service->record(['employee_id' => $this->employee->id, 'type' => 'kontrak_habis', 'last_working_day' => today()->addDays(3)->toDateString(), 'reason' => 'Kontrak tidak diperpanjang'], $this->hrd);
        $this->service->saveChecklist($exit, $this->hrd, array_fill(0, 6, true), null);
        $this->service->complete($exit->refresh(), $this->hrd);
        $this->assertTrue($this->employee->refresh()->is_active, 'Masih bekerja sampai hari terakhir.');

        $this->travel(4)->days();
        $this->artisan('karyawan:nonaktifkan-keluar')->assertSuccessful();
        $this->assertFalse($this->employee->refresh()->is_active);
        $this->assertFalse($this->employee->user->is_active);
    }

    public function test_panel_and_phone(): void
    {
        $this->employee->user->device()->firstOrCreate([], ['device_id' => 'hp-agus']);
        $phone = $this->actingAs($this->employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-agus');
        $phone->getJson(route('api.v1.my.resignation'))->assertOk()->assertJsonPath('notice_days', 30)->assertJsonPath('can_submit', true);
        $phone->postJson(route('api.v1.my.resignation.store'), ['last_working_day' => today()->addDays(31)->toDateString(), 'reason' => 'Membuka usaha sendiri'])
            ->assertCreated()->assertJsonPath('data.status', 'diajukan')->assertJsonPath('data.can_cancel', true);
        $exit = EmployeeExit::query()->sole();

        $this->actingAs($this->hrd, 'web');
        Livewire::test(ListEmployeeExits::class)->assertCanSeeTableRecords([$exit])->assertActionHidden('resign');
        Livewire::test(ViewEmployeeExit::class, ['record' => $exit->getRouteKey()])
            ->callAction('approve', data: ['note' => 'Diterima'])
            ->assertHasNoActionErrors()
            ->callAction('checklist', data: ['item_0' => true, 'item_1' => true, 'note' => 'ID card dan seragam sudah'])
            ->assertHasNoActionErrors();

        $this->assertSame(4, $exit->refresh()->pendingChecklistCount());
        $phone->getJson(route('api.v1.my.resignation'))->assertJsonPath('data.0.checklist.0.done', true)->assertJsonPath('can_submit', false);
    }
}
