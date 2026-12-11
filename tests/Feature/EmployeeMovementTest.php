<?php

namespace Tests\Feature;

use App\Enums\MovementStatus;
use App\Enums\MovementType;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmployeeMovements\Pages\ListEmployeeMovements;
use App\Filament\Resources\EmployeeMovements\Pages\ViewEmployeeMovement;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeMovement;
use App\Models\Position;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\EmployeeMovementService;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private User $director;

    private Employee $head;

    private Employee $newHead;

    private Employee $staff;

    private Position $headPosition;

    private Department $warehouse;

    private EmployeeMovementService $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(EmployeeMovementService::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->director = User::factory()->create();
        $this->director->assignRole(User::ROLE_DIRECTOR);

        $qc = Department::factory()->create(['name' => 'QC']);
        $this->warehouse = Department::factory()->create(['name' => 'Gudang']);
        $this->headPosition = Position::factory()->level(PositionLevel::Kepala)->create(['name' => 'Kepala QC']);
        $this->head = $this->employee($qc, $this->headPosition);
        $this->newHead = $this->employee($this->warehouse, Position::factory()->level(PositionLevel::Kepala)->create(['name' => 'Kepala Gudang']));
        $this->staff = $this->employee($qc, Position::factory()->level(PositionLevel::Staff)->create(['name' => 'Staff QC']), $this->head);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_hrd_proposes_director_approves_and_the_transfer_applies_on_its_date(): void
    {
        Notification::fake();
        $movement = $this->service->propose([
            'employee_id' => $this->staff->id,
            'type' => MovementType::Transfer->value,
            'effective_date' => '2026-11-10',
            'to_department_id' => $this->warehouse->id,
            'to_supervisor_id' => $this->newHead->id,
            'to_position_id' => $this->staff->position_id,
            'reason' => 'Gudang kekurangan orang untuk stock opname akhir tahun.',
        ], $this->hrd);

        $this->assertNull($movement->to_position_id, 'Jabatan yang sama tidak dicatat sebagai perubahan.');
        $this->assertSame(['Departemen: QC → Gudang', 'Atasan langsung: '.$this->head->name.' → '.$this->newHead->name], $movement->changes());
        Notification::assertSentTo($this->director, ActivityNotice::class);

        $this->assertRefused(fn () => $this->service->approve($movement, $this->hrd));
        $approved = $this->service->approve($movement, $this->director, 'Setuju');

        $this->assertSame('001/SK-MUT/HRD/XI/2026', $approved->number);
        $this->assertSame(MovementStatus::Approved, $approved->status);
        $this->assertSame($this->head->department_id, $this->staff->fresh()->department_id, 'Belum berubah sebelum tanggal berlaku.');

        CarbonImmutable::setTestNow('2026-11-10 00:40:00');
        $this->artisan('mutasi:berlakukan')->assertSuccessful();

        $staff = $this->staff->fresh();
        $this->assertSame($this->warehouse->id, $staff->department_id);
        $this->assertSame($this->newHead->id, $staff->supervisor_id);
        $this->assertSame(MovementStatus::Applied, $movement->fresh()->status);
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'berlaku'));
        Notification::assertSentTo($this->newHead->user, ActivityNotice::class);
    }

    public function test_promotion_effective_today_applies_immediately_and_rules_are_enforced(): void
    {
        $base = ['employee_id' => $this->staff->id, 'effective_date' => '2026-11-04', 'reason' => 'Kinerja sangat baik selama dua tahun.'];

        $this->assertRefused(fn () => $this->service->propose([...$base, 'type' => 'promosi', 'to_department_id' => $this->warehouse->id], $this->hrd));
        $this->assertRefused(fn () => $this->service->propose([...$base, 'type' => 'mutasi'], $this->hrd));
        $this->assertRefused(fn () => $this->service->propose([...$base, 'type' => 'promosi', 'to_position_id' => $this->headPosition->id, 'reason' => 'bagus'], $this->hrd));
        $this->assertRefused(fn () => $this->service->propose([...$base, 'type' => 'mutasi', 'to_supervisor_id' => $this->staff->id], $this->hrd));
        $this->assertRefused(fn () => $this->service->propose([...$base, 'type' => 'promosi', 'to_position_id' => $this->headPosition->id], $this->head->user));

        $promotion = $this->service->propose([...$base, 'type' => 'promosi', 'to_position_id' => $this->headPosition->id], $this->hrd);
        $this->assertRefused(fn () => $this->service->propose([...$base, 'type' => 'mutasi', 'to_department_id' => $this->warehouse->id], $this->hrd));

        $this->service->approve($promotion, $this->director);

        $this->assertSame($this->headPosition->id, $this->staff->fresh()->position_id);
        $this->assertSame(MovementStatus::Applied, $promotion->fresh()->status);
        $this->assertSame('001/SK-PRO/HRD/XI/2026', $promotion->fresh()->number);
    }

    public function test_rejected_or_cancelled_proposals_change_nothing(): void
    {
        $base = ['employee_id' => $this->staff->id, 'type' => 'mutasi', 'effective_date' => '2026-11-20', 'to_department_id' => $this->warehouse->id, 'reason' => 'Penyesuaian kebutuhan gudang.'];

        $rejected = $this->service->propose($base, $this->hrd);
        $this->assertRefused(fn () => $this->service->reject($rejected, $this->director, ''));
        $this->service->reject($rejected, $this->director, 'Tunggu evaluasi');
        $this->assertSame(MovementStatus::Rejected, $rejected->fresh()->status);
        $this->assertNull($rejected->fresh()->number);

        $cancelled = $this->service->propose($base, $this->hrd);
        $this->service->approve($cancelled, $this->director);
        $this->service->cancel($cancelled->fresh(), $this->hrd, 'Karyawan mengundurkan diri');

        CarbonImmutable::setTestNow('2026-11-21 00:40:00');
        $this->service->applyDue();
        $this->assertNotSame($this->warehouse->id, $this->staff->fresh()->department_id);
    }

    public function test_web_flow_print_and_phone_letters(): void
    {
        $this->actingAs($this->hrd);
        Livewire::test(ListEmployeeMovements::class)
            ->callAction('propose', [
                'employee_id' => $this->staff->id,
                'type' => MovementType::Promotion->value,
                'effective_date' => '2026-11-04',
                'to_position_id' => $this->headPosition->id,
                'reason' => 'Lulus evaluasi kepemimpinan dan posisi kosong.',
            ])
            ->assertHasNoActionErrors();
        $movement = EmployeeMovement::query()->sole();
        Livewire::test(ViewEmployeeMovement::class, ['record' => $movement->id])->assertActionHidden('approve');

        $this->actingAs($this->director);
        Livewire::test(ViewEmployeeMovement::class, ['record' => $movement->id])
            ->callAction('approve', ['note' => 'Selamat'])
            ->assertHasNoActionErrors();
        $this->assertSame(MovementStatus::Applied, $movement->fresh()->status);

        $this->actingAs($this->staff->user);
        $this->get(route('movements.print', $movement))->assertOk()->assertSee('Surat Keputusan Promosi Karyawan')->assertSee('Kepala QC')->assertSee('001/SK-PRO/HRD/XI/2026');
        $this->get(route('filament.admin.resources.mutasi-promosi.index'))->assertForbidden();
        $this->actingAs($this->newHead->user);
        $this->get(route('movements.print', $movement))->assertForbidden();

        $this->staff->user->device()->create(['device_id' => 'hp-1']);
        $this->actingAs($this->staff->user, 'sanctum')->withHeader('X-Device-Id', 'hp-1')
            ->getJson('/api/v1/my/letters')
            ->assertOk()
            ->assertJsonPath('data.0.type_label', 'SK Promosi')
            ->assertJsonPath('data.0.number', '001/SK-PRO/HRD/XI/2026');

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['movements'])));
        $this->getJson('/api/v1/my/letters')->assertOk()->assertJsonCount(0, 'data');
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak.');
        } catch (BusinessRuleException) {
            $this->addToAssertionCount(1);
        }
    }

    private function employee(Department $department, Position $position, ?Employee $supervisor = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => $position->id,
            'supervisor_id' => $supervisor?->id,
            'branch_id' => Branch::factory(),
        ]);
    }
}
