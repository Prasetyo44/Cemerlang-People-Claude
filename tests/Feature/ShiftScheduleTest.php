<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\OvertimeTiming;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\ShiftSchedulePage;
use App\Models\Attendance;
use App\Models\AttendanceMachine;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Services\FeatureSwitch;
use App\Services\MachineLogIngestor;
use App\Services\MenuAccess;
use App\Services\OvertimeService;
use App\Services\ShiftRoster;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShiftScheduleTest extends TestCase
{
    use RefreshDatabase;

    private ShiftRoster $roster;

    private Shift $morning;

    private Shift $afternoon;

    private Shift $night;

    private Department $production;

    private Employee $head;

    private Employee $operator;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);
        $this->roster = app(ShiftRoster::class);

        $this->morning = Shift::factory()->create(['name' => 'Shift Pagi']);
        $this->afternoon = Shift::factory()->create(['name' => 'Shift Siang', 'start_time' => '14:00', 'end_time' => '22:00', 'break_minutes' => 30]);
        $this->night = Shift::factory()->create(['name' => 'Shift Malam', 'start_time' => '22:00', 'end_time' => '06:00']);
        $this->production = Department::factory()->create(['name' => 'Produksi']);

        $manager = $this->employee(PositionLevel::Manager);
        $this->head = $this->employee(PositionLevel::Kepala, $manager);
        $this->operator = $this->employee(PositionLevel::Staff, $this->head, ['machine_pin' => '501']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_a_scheduled_night_shift_decides_lateness_and_the_scan_after_midnight_belongs_to_the_shift_day(): void
    {
        $this->roster->set($this->operator, $this->date('2026-11-05'), (string) $this->night->id, $this->head->user);
        CarbonImmutable::setTestNow('2026-11-06 09:00:00');

        app(MachineLogIngestor::class)->ingest(AttendanceMachine::factory()->create(), [
            $this->event('501', '2026-11-05 22:20:00'),
            $this->event('501', '2026-11-06 06:05:00'),
        ]);

        $attendance = Attendance::query()->where('employee_id', $this->operator->id)->sole();
        $this->assertSame('2026-11-05', $attendance->work_date->toDateString());
        $this->assertSame(AttendanceStatus::Late, $attendance->status);
        $this->assertSame(20, $attendance->late_minutes);
        $this->assertSame($this->night->id, $attendance->shift_id);
        $this->assertSame('06:05', $attendance->check_out_at->format('H:i'));

        $nextDay = app(AttendanceProcessor::class)->process($this->operator, $this->date('2026-11-06'));
        $this->assertNull($nextDay?->check_in_at, 'Scan pulang shift malam tidak boleh terhitung masuk pagi.');
    }

    public function test_a_scheduled_day_off_is_not_a_work_day_and_is_never_marked_absent(): void
    {
        $this->roster->set($this->operator, $this->date('2026-11-03'), 'libur', $this->head->user);

        $this->assertFalse(app(WorkCalendar::class)->isWorkDay($this->operator, $this->date('2026-11-03')));
        $this->assertTrue(app(WorkCalendar::class)->isWorkDay($this->operator, $this->date('2026-11-02')));
        $this->assertNull(app(AttendanceProcessor::class)->process($this->operator, $this->date('2026-11-03')));
        $this->assertSame(AttendanceStatus::Absent, app(AttendanceProcessor::class)->process($this->operator, $this->date('2026-11-02'))->status);
    }

    public function test_rotation_moves_people_to_the_next_shift_every_week_and_weekends_stay_overtime(): void
    {
        $count = $this->roster->rotate([$this->operator->id], $this->date('2026-11-09'), 3, [$this->morning->id, $this->afternoon->id, $this->night->id], $this->head->user);

        $this->assertSame(21, $count);
        $this->assertSame('Shift Pagi', $this->operator->shiftOn($this->date('2026-11-10'))->name);
        $this->assertSame('Shift Siang', $this->operator->shiftOn($this->date('2026-11-17'))->name);
        $this->assertSame('Shift Malam', $this->operator->shiftOn($this->date('2026-11-24'))->name);
        $this->assertNull($this->operator->shiftOn($this->date('2026-11-15')));
        $this->assertSame(Setting::DEFAULTS['attendance.overtime_only_weekdays'], [6, 0]);
        $this->assertCount(5, app(WorkCalendar::class)->workDays($this->operator, $this->date('2026-11-16'), $this->date('2026-11-22')));
    }

    public function test_only_hrd_and_supervisors_of_the_employee_can_change_the_schedule(): void
    {
        $outsider = $this->employee(PositionLevel::Kepala, null, [], Department::factory()->create(['name' => 'Gudang']));
        $hrd = $this->employee(PositionLevel::Staff, null, [], Department::factory()->create(['name' => 'HRD']));
        $hrd->user->assignRole(User::ROLE_HRD);

        $this->assertRefused(fn () => $this->roster->set($this->operator, $this->date('2026-11-05'), (string) $this->night->id, $outsider->user));
        $this->assertRefused(fn () => $this->roster->set($this->head, $this->date('2026-11-05'), (string) $this->night->id, $this->operator->user));
        $this->assertRefused(fn () => $this->roster->set($this->operator, $this->date('2026-10-01'), (string) $this->night->id, $this->head->user));
        $this->assertNotNull($this->roster->set($this->operator, $this->date('2026-11-05'), (string) $this->night->id, $hrd->user));

        $this->roster->set($this->operator, $this->date('2026-11-05'), '', $this->head->user);
        $this->assertSame('Shift Pagi', $this->operator->shiftOn($this->date('2026-11-05'))->name);
    }

    public function test_overtime_after_a_scheduled_afternoon_shift_starts_when_that_shift_ends(): void
    {
        $this->roster->set($this->operator, $this->date('2026-11-05'), (string) $this->afternoon->id, $this->head->user);
        $service = app(OvertimeService::class);

        try {
            $service->submit($this->head, $this->head->user, $this->date('2026-11-05'), OvertimeTiming::AfterShift, '17:00', '20:00', 0, 'Kejar order', 'Lini 1', [$this->operator->id]);
            $this->fail('Lembur harus mulai setelah shift siang selesai.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('22:00', $exception->getMessage());
        }

        $request = $service->submit($this->head, $this->head->user, $this->date('2026-11-05'), OvertimeTiming::AfterShift, '22:00', '23:30', 0, 'Kejar order', 'Lini 1', [$this->operator->id]);
        $this->assertSame('22:00', $request->participants->first()->regular_end_at->format('H:i'));
    }

    public function test_turning_the_feature_off_falls_back_to_the_fixed_shift(): void
    {
        $this->roster->set($this->operator, $this->date('2026-11-05'), 'libur', $this->head->user);
        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['shift_schedules'])));

        $this->assertSame('Shift Pagi', $this->operator->shiftOn($this->date('2026-11-05'))->name);
        $this->assertFalse(ShiftSchedulePage::canAccess());
    }

    public function test_supervisor_edits_the_week_on_the_web_and_the_employee_sees_it_on_the_phone(): void
    {
        $this->actingAs($this->head->user);
        Livewire::test(ShiftSchedulePage::class)
            ->assertSee($this->operator->name)
            ->call('setShift', $this->operator->id, '2026-11-05', (string) $this->afternoon->id)
            ->assertHasNoErrors();

        $this->assertSame($this->afternoon->id, ShiftSchedule::query()->where('employee_id', $this->operator->id)->sole()->shift_id);

        $this->actingAs($this->operator->user);
        Livewire::test(ShiftSchedulePage::class)->assertSee($this->operator->name)->assertDontSee($this->head->name)->assertActionHidden('rotate');

        $this->operator->user->device()->create(['device_id' => 'hp-op']);
        $this->actingAs($this->operator->user, 'sanctum')->withHeader('X-Device-Id', 'hp-op')
            ->getJson('/api/v1/my/schedule')
            ->assertOk()
            ->assertJsonCount(14, 'data')
            ->assertJsonPath('data.1.shift', 'Shift Siang')
            ->assertJsonPath('data.1.is_scheduled', true)
            ->assertJsonPath('data.0.shift', 'Shift Pagi')
            ->assertJsonPath('data.3.is_day_off', true);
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function employee(PositionLevel $level, ?Employee $supervisor = null, array $attributes = [], ?Department $department = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => ($department ?? $this->production)->id,
            'position_id' => Position::factory()->level($level),
            'shift_id' => $this->morning->id,
            'supervisor_id' => $supervisor?->id,
            ...$attributes,
        ]);
    }

    private function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    /**
     * @return array{userId: string, timestamp: string, punch: int}
     */
    private function event(string $pin, string $time): array
    {
        return ['userId' => $pin, 'timestamp' => CarbonImmutable::parse($time, 'Asia/Jakarta')->toIso8601String(), 'punch' => 0];
    }
}
