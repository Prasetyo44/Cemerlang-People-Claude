<?php

namespace Tests\Feature;

use App\Enums\SecurityHandoverStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\SecuritySchedulePage;
use App\Filament\Resources\SecurityHandovers\Pages\ListSecurityHandovers;
use App\Filament\Resources\SecurityHandovers\Pages\ViewSecurityHandover;
use App\Models\Branch;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\SecurityPostItem;
use App\Models\SecuritySchedule;
use App\Models\Shift;
use App\Models\User;
use App\Services\SecurityAttendanceService;
use App\Services\SecurityHandoverService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityHandoverTest extends TestCase
{
    use RefreshDatabase;

    private SecurityHandoverService $service;

    private Shift $day;

    private Shift $night;

    private Branch $branch;

    private SecurityGuard $danru;

    private SecurityGuard $dayGuard;

    private SecurityGuard $nightGuard;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 19:30:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(SecurityHandoverService::class);

        $this->day = Shift::factory()->create(['name' => 'Security Pagi', 'start_time' => '08:00', 'end_time' => '20:00', 'late_tolerance_minutes' => 10, 'is_security' => true, 'is_active' => true]);
        $this->night = Shift::factory()->create(['name' => 'Security Malam', 'start_time' => '20:00', 'end_time' => '08:00', 'late_tolerance_minutes' => 10, 'is_security' => true, 'is_active' => true]);
        $this->branch = Branch::factory()->create();
        $this->danru = $this->guard('Danru Pagi', ['is_squad_leader' => true]);
        $this->dayGuard = $this->guard('Petugas Pagi');
        $this->nightGuard = $this->guard('Petugas Malam');
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);

        SecurityPostItem::query()->create(['name' => 'HT - Charger HT', 'quantity' => '2 - 2', 'sort' => 1]);
        SecurityPostItem::query()->create(['name' => 'Senter', 'quantity' => '3', 'sort' => 2]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_danru_schedules_guards_in_own_branch_only_and_the_schedule_drives_lateness(): void
    {
        $otherBranchGuard = SecurityGuard::factory()->create(['branch_id' => Branch::factory()]);
        $date = CarbonImmutable::parse('2026-11-05');

        $this->service->setSchedule($this->nightGuard, $date, $this->night, $this->danru->user);
        $this->assertSame($this->night->id, $this->nightGuard->shiftOn($date)?->id);

        $this->expectBusinessRule(fn () => $this->service->setSchedule($otherBranchGuard, $date, $this->night, $this->danru->user), 'tidak bisa mengatur');
        $this->expectBusinessRule(fn () => $this->service->setSchedule($this->nightGuard, $date, $this->night, $this->dayGuard->user), 'tidak bisa mengatur');
        $this->expectBusinessRule(fn () => $this->service->setSchedule($this->nightGuard, $date, Shift::factory()->create(['is_security' => false]), $this->hrd), 'shift security');

        $this->service->setSchedule($otherBranchGuard, $date, $this->day, $this->hrd);
        $this->assertSame(2, SecuritySchedule::query()->count());

        $late = app(SecurityAttendanceService::class)->lateMinutes($this->nightGuard, CarbonImmutable::parse('2026-11-05 20:25'));
        $this->assertSame(25, $late);

        $this->service->setSchedule($this->nightGuard, $date, null, $this->danru->user);
        $this->assertNull(SecuritySchedule::query()->where('security_guard_id', $this->nightGuard->id)->first());

        CarbonImmutable::setTestNow('2026-11-11 09:00');
        $this->service->setSchedule($this->dayGuard, CarbonImmutable::parse('2026-11-04'), $this->day, $this->danru->user);
        $this->assertSame(1, $this->service->copyPreviousWeek(CarbonImmutable::parse('2026-11-09'), $this->danru->user));
        $this->assertSame($this->day->id, $this->dayGuard->shiftOn(CarbonImmutable::parse('2026-11-11'))?->id);
    }

    public function test_a_shift_logs_activities_hands_over_and_the_next_guard_receives_with_their_own_account(): void
    {
        CarbonImmutable::setTestNow('2026-11-04 07:55');
        $log = $this->service->start($this->dayGuard->user, $this->day, CarbonImmutable::parse('2026-11-04'), [$this->danru->id]);

        $this->assertSame(SecurityHandoverStatus::Open, $log->status);
        $this->assertEqualsCanonicalizing([$this->danru->id, $this->dayGuard->id], $log->guards()->pluck('security_guards.id')->all());
        $this->assertSame(['HT - Charger HT', 'Senter'], array_column($log->items, 'name'));
        $this->assertSame('SRT/20261104/01', $log->code);
        $this->expectBusinessRule(fn () => $this->service->start($this->danru->user, $this->day, CarbonImmutable::parse('2026-11-04'), []), 'Masih ada buku jaga');

        CarbonImmutable::setTestNow('2026-11-04 19:35');
        $this->expectBusinessRule(fn () => $this->service->handOver($log, $this->dayGuard->user, 'Aman'), 'minimal satu uraian');
        $this->expectBusinessRule(fn () => $this->service->addEntry($log, $this->nightGuard->user, now()->toImmutable(), 'Patroli area aman'), 'Hanya petugas yang jaga');
        $this->service->addEntry($log, $this->dayGuard->user, CarbonImmutable::parse('2026-11-04 10:08'), 'Patroli awal, situasi area aman.');
        $this->expectBusinessRule(fn () => $this->service->updateItems($log, [['name' => 'Senter', 'quantity' => '3', 'condition' => 'rusak']], $this->dayGuard->user), 'keterangan');
        $this->service->updateItems($log, [['name' => 'Senter', 'quantity' => '3', 'condition' => 'rusak', 'note' => '1 mati'], ['name' => '', 'quantity' => '1']], $this->dayGuard->user);
        $this->service->handOver($log, $this->dayGuard->user, 'Situasi aman kondusif.');

        $this->expectBusinessRule(fn () => $this->service->addEntry($log->refresh(), $this->dayGuard->user, now()->toImmutable(), 'Terlambat ditulis'), 'sudah diserahkan');
        $this->expectBusinessRule(fn () => $this->service->receive($log, $this->dayGuard->user, $this->night, CarbonImmutable::parse('2026-11-04'), [], null), 'petugas shift berikutnya');

        CarbonImmutable::setTestNow('2026-11-04 19:55');
        $next = $this->service->receive($log, $this->nightGuard->user, $this->night, CarbonImmutable::parse('2026-11-04'), [], 'Senter dicek');

        $this->assertSame(SecurityHandoverStatus::Received, $log->refresh()->status);
        $this->assertSame($this->nightGuard->user_id, $log->received_by_user_id);
        $this->assertSame(SecurityHandoverStatus::Open, $next->status);
        $this->assertSame($log->id, $next->previous_id);
        $this->assertSame('2026-11-05 08:00', $next->ends_at->format('Y-m-d H:i'));
        $this->assertSame([['name' => 'Senter', 'quantity' => '3', 'condition' => 'rusak', 'note' => '1 mati']], $next->items);
        $this->assertStringContainsString('Menerima tugas', $next->entries()->first()->description);

        $this->expectBusinessRule(fn () => $this->service->acknowledge($log, $this->dayGuard->user), 'Danru atau HRD');
        $this->service->acknowledge($log, $this->danru->user);
        $this->assertNotNull($log->refresh()->acknowledged_at);
    }

    public function test_guards_use_the_web_pages_and_only_see_their_own_location(): void
    {
        $otherLog = SecurityHandover::query()->create([
            'code' => 'SRT/20261104/09', 'branch_id' => Branch::factory()->create()->id, 'shift_id' => $this->day->id, 'shift_name' => 'Pagi', 'work_date' => '2026-11-04',
            'starts_at' => '2026-11-04 08:00', 'ends_at' => '2026-11-04 20:00', 'status' => SecurityHandoverStatus::Open, 'items' => [],
        ]);
        $this->service->setSchedule($this->dayGuard, CarbonImmutable::parse('2026-11-04'), $this->day, $this->hrd);
        $this->service->setSchedule($this->danru, CarbonImmutable::parse('2026-11-04'), $this->day, $this->hrd);

        $this->actingAs($this->dayGuard->user);
        $this->get(SecuritySchedulePage::getUrl())->assertOk()->assertSee('Petugas Pagi')->assertDontSee('<select', false);

        Livewire::test(ListSecurityHandovers::class)
            ->assertCanNotSeeTableRecords([$otherLog])
            ->mountAction('start')
            ->assertSchemaStateSet(['shift_id' => $this->day->id, 'work_date' => '2026-11-04'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $log = SecurityHandover::query()->where('branch_id', $this->branch->id)->sole();
        $this->assertEqualsCanonicalizing([$this->danru->id, $this->dayGuard->id], $log->guards()->pluck('security_guards.id')->all());

        Livewire::test(ViewSecurityHandover::class, ['record' => $log->getRouteKey()])
            ->assertSee('HT - Charger HT')
            ->callAction('addEntry', data: ['time' => '19:10', 'description' => 'Patroli sore, situasi aman.', 'note' => null])
            ->assertHasNoActionErrors()
            ->callAction('handOver', data: ['summary' => 'Situasi aman kondusif.'])
            ->assertHasNoActionErrors();

        $this->assertSame('2026-11-04 19:10', $log->entries()->sole()->occurred_at->format('Y-m-d H:i'));
        $this->get('/serah-terima/'.$otherLog->id)->assertNotFound();

        $this->actingAs($this->nightGuard->user);
        Livewire::test(ViewSecurityHandover::class, ['record' => $log->getRouteKey()])
            ->callAction('receive', data: ['shift_id' => $this->night->id, 'work_date' => '2026-11-04', 'guard_ids' => [], 'note' => null])
            ->assertHasNoActionErrors()
            ->assertRedirect();

        $this->actingAs($this->danru->user);
        $this->get(SecuritySchedulePage::getUrl())->assertOk()->assertSee('<select', false);
        Livewire::test(SecuritySchedulePage::class)->call('setShift', $this->nightGuard->id, '2026-11-06', (string) $this->night->id);
        $this->assertSame($this->night->id, $this->nightGuard->shiftOn(CarbonImmutable::parse('2026-11-06'))?->id);
        Livewire::test(ViewSecurityHandover::class, ['record' => $log->getRouteKey()])->callAction('acknowledge')->assertHasNoActionErrors();
        $this->assertSame($this->danru->user_id, $log->refresh()->acknowledged_by_user_id);

        $this->actingAs($this->hrd);
        $this->get('/serah-terima')->assertOk()->assertSee('Petugas Pagi');
        $this->get('/barang-pos-jaga')->assertOk();
        $this->assertSame(0, SecurityAttendance::query()->count());
    }

    public function test_the_phone_app_runs_a_full_handover_and_shows_the_schedule(): void
    {
        CarbonImmutable::setTestNow('2026-11-04 07:50');
        $this->service->setSchedule($this->dayGuard, CarbonImmutable::parse('2026-11-04'), $this->day, $this->hrd);
        $this->service->setSchedule($this->nightGuard, CarbonImmutable::parse('2026-11-04'), $this->night, $this->hrd);
        foreach ([[$this->dayGuard, 'hp-pagi'], [$this->nightGuard, 'hp-malam'], [$this->danru, 'hp-danru']] as [$guard, $device]) {
            $guard->user->device()->create(['device_id' => $device]);
        }
        $day = fn () => $this->actingAs($this->dayGuard->user, 'sanctum')->withHeader('X-Device-Id', 'hp-pagi');

        $day()->getJson('/api/v1/gate/handover')->assertOk()
            ->assertJsonPath('active', null)
            ->assertJsonPath('defaults.shift_id', $this->day->id)
            ->assertJsonPath('defaults.guard_ids', [$this->dayGuard->id])
            ->assertJsonCount(2, 'shifts');

        $id = $day()->postJson('/api/v1/gate/handover', ['shift_id' => $this->day->id, 'work_date' => '2026-11-04', 'guard_ids' => []])
            ->assertCreated()->assertJsonPath('data.can_write', true)->json('data.id');

        CarbonImmutable::setTestNow('2026-11-04 19:40');
        $day()->postJson("/api/v1/gate/handover/{$id}/entries", ['time' => '19:30', 'description' => 'Menjelang serah terima, situasi aman.'])
            ->assertOk()->assertJsonPath('data.entries.0.time', '19:30');
        $day()->postJson("/api/v1/gate/handover/{$id}/items", ['items' => [['name' => 'Senter', 'quantity' => '3', 'condition' => 'hilang', 'note' => 'Kurang 1']]])
            ->assertOk()->assertJsonPath('data.item_issues', 1);
        $day()->postJson("/api/v1/gate/handover/{$id}/hand-over", ['summary' => 'Situasi aman kondusif.'])->assertOk()->assertJsonPath('data.status', 'diserahkan');

        CarbonImmutable::setTestNow('2026-11-04 19:55');
        $night = fn () => $this->actingAs($this->nightGuard->user, 'sanctum')->withHeader('X-Device-Id', 'hp-malam');
        $night()->getJson('/api/v1/gate/handover')->assertOk()
            ->assertJsonPath('active.id', $id)
            ->assertJsonPath('active.can_receive', true)
            ->assertJsonPath('defaults.shift_id', $this->night->id);
        $nextId = $night()->postJson("/api/v1/gate/handover/{$id}/receive", ['shift_id' => $this->night->id, 'work_date' => '2026-11-04', 'guard_ids' => [], 'note' => null])
            ->assertOk()->assertJsonPath('data.status', 'berjalan')->json('data.id');
        $this->assertNotSame($id, $nextId);

        $danru = fn () => $this->actingAs($this->danru->user, 'sanctum')->withHeader('X-Device-Id', 'hp-danru');
        $danru()->getJson('/api/v1/gate/handover')->assertOk()->assertJsonPath('history.0.id', $id)->assertJsonPath('is_squad_leader', true);
        $danru()->getJson("/api/v1/gate/handover/{$id}")->assertOk()->assertJsonPath('data.can_acknowledge', true);
        $danru()->postJson("/api/v1/gate/handover/{$id}/acknowledge")->assertOk()->assertJsonPath('data.acknowledged_by', $this->danru->name);

        $night()->getJson('/api/v1/gate/schedule?start=2026-11-04')->assertOk()
            ->assertJsonPath('data.0.my_shift', 'Security Malam')
            ->assertJsonCount(2, 'data.0.shifts');

        $employee = User::factory()->create();
        $employee->device()->create(['device_id' => 'hp-x']);
        $this->actingAs($employee, 'sanctum')->withHeader('X-Device-Id', 'hp-x')->getJson('/api/v1/gate/handover')->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function guard(string $name, array $attributes = []): SecurityGuard
    {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole(User::ROLE_SECURITY);

        return SecurityGuard::factory()->create(['name' => $name, 'user_id' => $user->id, 'branch_id' => $this->branch->id, 'shift_id' => $this->day->id, ...$attributes]);
    }

    private function expectBusinessRule(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail("Seharusnya ditolak: {$message}");
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
