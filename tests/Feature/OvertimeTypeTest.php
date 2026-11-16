<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\OvertimePayMethod;
use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\OvertimeSettings;
use App\Filament\Resources\OvertimeRequests\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeTypes\Pages\ManageOvertimeTypes;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\ApprovalWorkflow;
use App\Services\DailyWorkerPay;
use App\Services\OvertimeService;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class OvertimeTypeTest extends TestCase
{
    use RefreshDatabase;

    private OvertimeService $service;

    private Shift $sixDayShift;

    private Department $production;

    private Employee $manager;

    private Employee $head;

    private Employee $operator;

    private User $hrdUser;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        Notification::fake();
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->service = app(OvertimeService::class);
        $this->sixDayShift = Shift::factory()->create(['work_days' => [1, 2, 3, 4, 5, 6]]);
        $this->production = Department::factory()->create(['name' => 'Produksi']);
        $this->manager = $this->employee(PositionLevel::Manager);
        $this->head = $this->employee(PositionLevel::Kepala, $this->manager);
        $this->operator = $this->employee(PositionLevel::Staff, $this->head, ['employment_type' => EmploymentType::DailyWorker]);
        $this->hrdUser = $this->employee(PositionLevel::Staff, $this->manager)->user;
        $this->hrdUser->assignRole(User::ROLE_HRD);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_saturday_and_sunday_are_always_overtime_even_for_a_six_day_shift(): void
    {
        $saturday = CarbonImmutable::parse('2026-11-07');

        $this->assertFalse(app(WorkCalendar::class)->isWorkDay($this->operator, $saturday));
        $this->assertRefused(fn () => $this->submit(OvertimeTiming::AfterShift, '17:00', '20:00', $saturday), 'harus pada hari kerja');

        $request = $this->approved($this->submit(OvertimeTiming::DayOff, '08:00', '15:00', $saturday));
        $this->attend($saturday, '07:55', '15:05');

        $summary = app(DailyWorkerPay::class)->summarize($this->operator, CarbonImmutable::parse('2026-11-05'), CarbonImmutable::parse('2026-11-11'));
        $this->assertSame(0, $summary['paid_days'], 'Masuk Sabtu tidak dihitung hari masuk Harian Lepas.');
        $this->assertSame('Masuk (lembur)', $summary['days'][2]['label']);
        $this->assertSame(6, $request->participants()->sole()->paid_hours, 'Tetapi dihitung lembur lewat SPL.');

        Setting::put('attendance.overtime_only_weekdays', [0]);
        $this->assertTrue(app(WorkCalendar::class)->isWorkDay($this->operator, $saturday), 'Perusahaan bisa mengembalikan Sabtu jadi hari kerja di Aturan Lembur.');
    }

    public function test_each_overtime_type_is_paid_by_its_own_rule(): void
    {
        $default = OvertimeType::default();
        $washing = OvertimeType::query()->where('name', 'Lembur Cuci Jerigen')->sole();
        $washing->update(['pay_method' => OvertimePayMethod::PerUnit, 'rate' => 1_000, 'unit_label' => 'jerigen']);
        $spray = OvertimeType::query()->where('name', 'Lembur Spray')->sole();
        $spray->update(['pay_method' => OvertimePayMethod::FixedHourly, 'rate' => 25_000, 'uses_multiplier' => false]);
        $loading = OvertimeType::create(['name' => 'Bongkar Container', 'pay_method' => OvertimePayMethod::PerPerson, 'rate' => 100_000, 'gets_meal_allowance' => false]);

        $this->paidParticipant($default, '2026-11-08', hours: 3, multiplier: 2);
        $this->paidParticipant($spray, '2026-11-08', hours: 2, multiplier: 2);
        $this->paidParticipant($washing, '2026-11-09', hours: 4, multiplier: 1, quantity: 150);
        $this->paidParticipant($loading, '2026-11-10', hours: 5, multiplier: 1);

        $totals = OvertimeParticipant::totalsFor($this->operator->id, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), 20_000);

        $this->assertSame(120_000 + 50_000 + 150_000 + 100_000, $totals['pay'], 'Biasa 3j×2×Rp20rb, spray 2j×Rp25rb tanpa pengali, cuci 150 jerigen×Rp1rb, bongkar Rp100rb/orang.');
        $this->assertSame(8.0, $totals['weighted_hours'], 'Jam hanya dari jenis per jam.');
        $this->assertStringContainsString('Rp1.000 per jerigen', $washing->refresh()->summary());
    }

    public function test_piecework_needs_a_quantity_and_meal_allowance_follows_the_type(): void
    {
        $washing = OvertimeType::query()->where('name', 'Lembur Cuci Jerigen')->sole();
        $washing->update(['pay_method' => OvertimePayMethod::PerUnit, 'rate' => 1_000, 'unit_label' => 'jerigen', 'gets_meal_allowance' => false]);

        $request = $this->approved($this->submit(OvertimeTiming::AfterShift, '17:00', '21:00', CarbonImmutable::parse('2026-11-04'), $washing));
        $this->attend(CarbonImmutable::parse('2026-11-04'), '07:55', '21:05');
        $participant = $request->participants()->sole();
        CarbonImmutable::setTestNow('2026-11-04 21:30:00');

        $this->assertSame(0, $participant->refresh()->meal_allowance, 'Jenis ini tidak dapat uang makan.');
        $this->assertRefused(fn () => $this->service->recordResult($participant, $this->head->user, OvertimeResult::Done, 'Cuci jerigen selesai', null), 'jumlah hasil (jerigen)');

        $this->service->recordResult($participant, $this->head->user, OvertimeResult::Done, 'Cuci jerigen selesai', null, 85);
        $this->assertSame(85_000, OvertimeParticipant::totalsFor($this->operator->id, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'))['pay']);
    }

    public function test_hrd_and_it_manage_types_and_heads_pick_one_in_the_spl_form(): void
    {
        $spray = OvertimeType::query()->where('name', 'Lembur Spray')->sole();

        foreach ([$this->hrdUser, $this->superAdmin()] as $user) {
            $this->actingAs($user)->get('/jenis-lembur')->assertOk()->assertSee('Lembur Cuci Jerigen');
        }

        $this->actingAs($this->head->user)->get('/jenis-lembur')->assertForbidden();

        Livewire::actingAs($this->head->user)->test(CreateOvertimeRequest::class)
            ->fillForm([
                'overtime_type_id' => $spray->id, 'work_date' => '2026-11-04', 'timing' => OvertimeTiming::AfterShift->value, 'break_minutes' => 0,
                'start_time' => '17:00', 'end_time' => '20:00', 'location' => 'Ruang spray', 'work_description' => 'Spray drum', 'participant_ids' => [$this->operator->id],
            ])
            ->call('submit')
            ->assertHasNoFormErrors();

        $this->assertSame($spray->id, OvertimeRequest::query()->sole()->overtime_type_id);

        $this->head->user->device()->create(['device_id' => 'hp-kepala']);
        $this->actingAs($this->head->user, 'sanctum')->withHeader('X-Device-Id', 'hp-kepala')
            ->getJson(route('api.v1.overtime.participants'))
            ->assertOk()->assertJsonPath('overtime_types.0.name', 'Lembur Biasa');
        $this->postJson(route('api.v1.overtime.store'), [
            'work_date' => '2026-11-05', 'timing' => 'setelah_shift', 'start_time' => '17:00', 'end_time' => '19:00', 'overtime_type_id' => $spray->id,
            'work_description' => 'Spray drum', 'location' => 'Ruang spray', 'participant_ids' => [$this->operator->id],
        ])->assertCreated()->assertJsonPath('data.overtime_type', 'Lembur Spray');
    }

    public function test_hrd_only_changes_rates_while_the_it_team_controls_how_overtime_is_counted(): void
    {
        $spray = OvertimeType::query()->where('name', 'Lembur Spray')->sole();

        Livewire::actingAs($this->hrdUser)->test(ManageOvertimeTypes::class)
            ->assertActionHidden('create')
            ->mountTableAction('edit', $spray)
            ->assertFormFieldDisabled('pay_method')
            ->assertFormFieldDisabled('name')
            ->assertFormFieldEnabled('rate')
            ->setTableActionData(['pay_method' => OvertimePayMethod::PerPerson->value, 'name' => 'Diubah HRD', 'rate' => 30_000])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $spray->refresh();
        $this->assertSame(30_000, $spray->rate, 'HRD boleh mengubah tarif.');
        $this->assertSame('Lembur Spray', $spray->name);
        $this->assertSame(OvertimePayMethod::EmployeeRate, $spray->pay_method, 'Cara hitung tetap, hanya Tim IT yang bisa mengubah.');
        $this->assertFalse($this->hrdUser->can('create', OvertimeType::class));
        $this->assertFalse($this->hrdUser->can('delete', $spray));

        Livewire::actingAs($this->superAdmin())->test(ManageOvertimeTypes::class)
            ->assertActionVisible('create')
            ->callTableAction('edit', $spray, ['pay_method' => OvertimePayMethod::FixedHourly->value, 'rate' => 25_000])
            ->assertHasNoTableActionErrors();

        $this->assertSame(OvertimePayMethod::FixedHourly, $spray->refresh()->pay_method);
    }

    public function test_hrd_can_only_read_the_overtime_rules_page(): void
    {
        Livewire::actingAs($this->hrdUser)->test(OvertimeSettings::class)
            ->assertFormFieldDisabled('overtime_only_weekdays')
            ->assertSee('Hanya bisa dilihat')
            ->call('save')
            ->assertForbidden();

        $this->assertSame([6, 0], Setting::get('attendance.overtime_only_weekdays'));
    }

    public function test_overtime_only_days_are_set_from_the_overtime_rules_page(): void
    {
        Livewire::actingAs($this->superAdmin())->test(OvertimeSettings::class)
            ->assertFormSet(['overtime_only_weekdays' => [6, 0], 'saturday_multiplier' => 1])
            ->fillForm(['overtime_only_weekdays' => [0], 'saturday_multiplier' => 1.5])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([0], Setting::get('attendance.overtime_only_weekdays'));
        $this->assertSame(1.5, Setting::get('overtime.saturday_multiplier'));
    }

    private function paidParticipant(OvertimeType $type, string $date, int $hours, float $multiplier, ?float $quantity = null): void
    {
        $request = OvertimeRequest::create([
            'code' => 'SPL/'.$type->id.'/'.$date, 'requester_employee_id' => $this->head->id, 'department_id' => $this->production->id, 'overtime_type_id' => $type->id,
            'work_date' => $date, 'timing' => OvertimeTiming::AfterShift, 'start_at' => $date.' 17:00', 'end_at' => $date.' 20:00',
            'work_description' => 'Contoh', 'location' => 'Pabrik', 'status' => 'disetujui',
        ]);
        OvertimeParticipant::create([
            'overtime_request_id' => $request->id, 'employee_id' => $this->operator->id, 'regular_start_at' => $date.' 08:00', 'regular_end_at' => $date.' 17:00',
            'actual_minutes' => $hours * 60, 'paid_hours' => $hours, 'multiplier' => $multiplier, 'quantity' => $quantity,
        ]);
    }

    private function submit(OvertimeTiming $timing, string $start, string $end, CarbonImmutable $date, ?OvertimeType $type = null): OvertimeRequest
    {
        return $this->service->submit($this->head, $this->head->user, $date, $timing, $start, $end, 0, 'Kejar order', 'Pabrik', [$this->operator->id], $type);
    }

    private function approved(OvertimeRequest $request): OvertimeRequest
    {
        $workflow = app(ApprovalWorkflow::class);
        $workflow->approve($request->currentStep(), $this->manager->user);
        $workflow->approve($request->refresh()->currentStep(), $this->hrdUser);

        return $request->refresh();
    }

    private function attend(CarbonImmutable $date, string $in, string $out): void
    {
        Attendance::create([
            'employee_id' => $this->operator->id, 'work_date' => $date->toDateString(), 'shift_id' => $this->sixDayShift->id,
            'check_in_at' => $date->toDateString()." {$in}:00", 'check_out_at' => $date->toDateString()." {$out}:00", 'status' => AttendanceStatus::Present,
        ]);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(User::ROLE_SUPER_ADMIN);

        return $user;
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function employee(PositionLevel $level, ?Employee $supervisor = null, array $attributes = []): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $this->production->id,
            'position_id' => Position::factory()->level($level),
            'shift_id' => $this->sixDayShift->id,
            'supervisor_id' => $supervisor?->id,
            ...$attributes,
        ]);
    }
}
