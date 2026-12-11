<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\OvertimeAdditionStatus;
use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Enums\PositionLevel;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Pages\OvertimeSettings;
use App\Filament\Resources\OvertimeRequests\OvertimeRequestResource;
use App\Filament\Resources\OvertimeRequests\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeRequests\Pages\ListOvertimeRequests;
use App\Filament\Resources\OvertimeRequests\Pages\ViewOvertimeRequest;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\ApprovalWorkflow;
use App\Services\OvertimeCalculator;
use App\Services\OvertimeCostReport;
use App\Services\OvertimeService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class OvertimeTest extends TestCase
{
    use RefreshDatabase;

    private OvertimeService $service;

    private ApprovalWorkflow $workflow;

    private Shift $shift;

    private Department $production;

    private Employee $manager;

    private Employee $head;

    private Employee $operatorA;

    private Employee $operatorB;

    private User $hrdUser;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        Notification::fake();
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->service = app(OvertimeService::class);
        $this->workflow = app(ApprovalWorkflow::class);
        $this->shift = Shift::factory()->create();
        $this->production = Department::factory()->create(['name' => 'Produksi']);

        $this->manager = $this->employee(PositionLevel::Manager);
        $this->head = $this->employee(PositionLevel::Kepala, $this->manager);
        $this->operatorA = $this->employee(PositionLevel::Staff, $this->head);
        $this->operatorB = $this->employee(PositionLevel::Staff, $this->head);

        $this->hrdUser = $this->employee(PositionLevel::Staff, $this->manager, Department::factory()->create(['name' => 'HRD']))->user;
        $this->hrdUser->assignRole(User::ROLE_HRD);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_head_submits_collective_overtime_that_goes_to_manager_then_hrd(): void
    {
        $request = $this->submitAfterShift([$this->operatorA, $this->operatorB]);

        $this->assertSame('SPL/202611/0001', $request->code);
        $this->assertSame(RequestStatus::Pending, $request->status);
        $this->assertSame('2026-11-04 17:00', $request->start_at->format('Y-m-d H:i'));
        $this->assertSame(['Manager', 'HRD'], $request->approvalSteps->pluck('label')->all());
        $this->assertSame($this->manager->id, $request->currentStep()->approver_employee_id);
        $this->assertSame(1, ApprovalInbox::pendingStepsFor($this->manager->user)->count());

        $this->workflow->approve($request->currentStep(), $this->manager->user);
        $this->workflow->approve($request->refresh()->currentStep(), $this->hrdUser);

        $this->assertSame(RequestStatus::Approved, $request->refresh()->status);
        $this->assertSame('Belum ada absen masuk', $request->participants->first()->calculation_note);
        Notification::assertSentTo([$this->operatorA->user, $this->operatorB->user], ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, $request->code));
    }

    public function test_staff_cannot_submit_and_head_cannot_add_other_departments_or_managers(): void
    {
        $this->assertRefused(fn () => $this->service->submit($this->operatorA, $this->operatorA->user, $this->today(), OvertimeTiming::AfterShift, '17:00', '19:00', 0, 'Packing order', 'Gudang', [$this->operatorA->id]), 'Kepala bagian');

        $outsider = $this->employee(PositionLevel::Staff, null, Department::factory()->create(['name' => 'Gudang']));
        $this->assertRefused(fn () => $this->submitAfterShift([$outsider]), 'departemen Anda');
        $this->assertRefused(fn () => $this->submitAfterShift([$this->manager]), 'jenjang Manager');
    }

    public function test_admin_position_allowed_by_hrd_can_submit_overtime_for_their_department(): void
    {
        $admin = $this->employee(PositionLevel::Staff, $this->head);
        $this->assertFalse(OvertimeService::userCanSubmit($admin->user));

        $admin->position->update(['can_submit_overtime' => true]);
        $admin->refresh();

        $this->assertTrue(OvertimeService::userCanSubmit($admin->user));
        $request = $this->service->submit($admin, $admin->user, $this->today(), OvertimeTiming::AfterShift, '17:00', '19:00', 0, 'Packing order ekspor', 'Gudang produksi', [$this->operatorA->id, $this->operatorB->id]);

        $this->assertSame($admin->id, $request->requester_employee_id);
        $this->assertSame(2, $request->participants()->count());
        $this->assertNotSame($admin->id, $request->currentStep()->approver_employee_id);

        $this->actingAs($admin->user);
        Livewire::test(ListOvertimeRequests::class)->assertActionVisible('submitOvertime');

        $outsider = $this->employee(PositionLevel::Staff, null, Department::factory()->create(['name' => 'Gudang']));
        $this->assertRefused(fn () => $this->service->submit($admin, $admin->user, $this->today(), OvertimeTiming::AfterShift, '17:00', '19:00', 0, 'Packing order', 'Gudang', [$outsider->id]), 'departemen Anda');
    }

    public function test_times_must_fit_the_shift_and_the_day_type(): void
    {
        $this->assertRefused(fn () => $this->submit(OvertimeTiming::AfterShift, '16:00', '19:00'), 'paling cepat 17:00');
        $this->assertRefused(fn () => $this->submit(OvertimeTiming::BeforeShift, '06:00', '09:00', CarbonImmutable::parse('2026-11-05')), 'paling lambat 08:00');
        $this->assertRefused(fn () => $this->submit(OvertimeTiming::DayOff, '08:00', '12:00', CarbonImmutable::parse('2026-11-05')), 'hari kerja');
        $this->assertRefused(fn () => $this->submit(OvertimeTiming::BeforeShift, '05:00', '08:00'), 'sebelum lembur dimulai');
    }

    public function test_the_same_employee_cannot_be_booked_twice_at_overlapping_times(): void
    {
        $first = $this->submitAfterShift([$this->operatorA]);

        $this->assertRefused(fn () => $this->submit(OvertimeTiming::AfterShift, '18:00', '21:00'), $first->code);
    }

    public function test_participants_cannot_approve_and_approval_must_happen_before_overtime_starts(): void
    {
        $request = $this->submitAfterShift([$this->operatorA]);
        $this->assertFalse($this->workflow->canAct($request->currentStep(), $this->operatorA->user));

        CarbonImmutable::setTestNow('2026-11-04 17:01:00');

        $this->assertRefused(fn () => $this->workflow->approve($request->currentStep(), $this->manager->user), 'sebelum lembur dimulai');
    }

    public function test_after_shift_minutes_follow_actual_check_out_with_rounding_and_meal_allowance(): void
    {
        $request = $this->approved($this->submitAfterShift([$this->operatorA, $this->operatorB]));

        $this->attend($this->operatorA, '07:55', '19:58');
        $this->attend($this->operatorB, '07:50', '20:05');

        $a = $this->participant($request, $this->operatorA);
        $b = $this->participant($request, $this->operatorB);

        $this->assertSame([178, 3, 0], [$a->actual_minutes, $a->paid_hours, $a->meal_allowance], '2 jam 58 menit dibulatkan 3 jam, belum dapat uang makan.');
        $this->assertSame([185, 3, 15000], [$b->actual_minutes, $b->paid_hours, $b->meal_allowance]);
        $this->assertSame(1.0, $b->multiplier);
    }

    public function test_delivery_staff_get_no_meal_allowance(): void
    {
        $delivery = Department::factory()->create(['name' => 'Delivery']);
        $deliveryHead = $this->employee(PositionLevel::Kepala, $this->manager, $delivery);
        $driver = $this->employee(PositionLevel::Staff, $deliveryHead, $delivery);

        $request = $this->approved($this->service->submit($deliveryHead, $deliveryHead->user, $this->today(), OvertimeTiming::AfterShift, '17:00', '21:00', 0, 'Antar barang', 'Rute Tangerang', [$driver->id]));
        $this->attend($driver, '08:00', '21:00');

        $this->assertSame([240, 0], [$this->participant($request, $driver)->actual_minutes, $this->participant($request, $driver)->meal_allowance]);
    }

    public function test_before_shift_counts_only_until_the_regular_start(): void
    {
        $request = $this->approved($this->submit(OvertimeTiming::BeforeShift, '05:00', '08:00', CarbonImmutable::parse('2026-11-05')));

        $this->attend($this->operatorA, '04:50', '17:05', '2026-11-05');

        $participant = $this->participant($request, $this->operatorA);
        $this->assertSame([180, 3, 15000], [$participant->actual_minutes, $participant->paid_hours, $participant->meal_allowance]);
    }

    public function test_sunday_overtime_counts_all_worked_time_minus_break_at_double_rate(): void
    {
        $request = $this->approved($this->submit(OvertimeTiming::DayOff, '08:00', '15:00', CarbonImmutable::parse('2026-11-08')));

        $this->attend($this->operatorA, '08:02', '15:10', '2026-11-08');

        $participant = $this->participant($request, $this->operatorA);
        $this->assertSame([368, 6, 2.0], [$participant->actual_minutes, $participant->paid_hours, $participant->multiplier]);
    }

    public function test_rounding_rule(): void
    {
        $this->assertSame([0, 1, 1, 2, 3], array_map(OvertimeCalculator::roundHours(...), [29, 30, 89, 90, 178]));
    }

    public function test_requester_cancels_before_start_but_not_after(): void
    {
        $request = $this->submitAfterShift([$this->operatorA]);
        $this->assertSame(RequestStatus::Cancelled, $this->service->cancel($request, $this->head->user, 'Order batal')->status);

        $second = $this->submitAfterShift([$this->operatorA]);
        CarbonImmutable::setTestNow('2026-11-04 17:30:00');
        $this->assertRefused(fn () => $this->service->cancel($second, $this->head->user, 'Terlambat'), 'sebelum lembur dimulai');
    }

    public function test_result_is_recorded_after_overtime_and_unfinished_work_needs_a_follow_up(): void
    {
        $request = $this->approved($this->submitAfterShift([$this->operatorA]));
        $participant = $this->participant($request, $this->operatorA);

        $this->assertRefused(fn () => $this->service->recordResult($participant, $this->head->user, OvertimeResult::Done, 'Packing selesai', null), 'setelah lembur selesai');

        CarbonImmutable::setTestNow('2026-11-04 20:30:00');
        $this->assertRefused(fn () => $this->service->recordResult($participant, $this->head->user, OvertimeResult::Unfinished, 'Baru separuh', ''), 'tindak lanjut');

        $this->service->recordResult($participant, $this->operatorA->user, OvertimeResult::Unfinished, 'Baru separuh', 'Lanjut besok pagi');
        $this->assertSame(OvertimeResult::Unfinished, $participant->refresh()->result);
    }

    public function test_overtime_form_page_summarises_duration_and_participants(): void
    {
        $this->actingAs($this->head->user);
        $this->get(OvertimeRequestResource::getUrl('create'))->assertOk()->assertSee('Ajukan SPL lembur');

        Livewire::test(CreateOvertimeRequest::class)
            ->fillForm(['start_time' => '22:00', 'end_time' => '01:30', 'break_minutes' => 30, 'participant_ids' => [$this->operatorA->id, $this->operatorB->id]])
            ->assertSee('3 jam')
            ->assertSee('2 orang');

        $this->actingAs($this->operatorA->user)->get(OvertimeRequestResource::getUrl('create'))->assertForbidden();
    }

    public function test_head_submits_from_the_panel_and_business_errors_show_as_a_notification(): void
    {
        $this->actingAs($this->head->user);

        Livewire::test(CreateOvertimeRequest::class)
            ->fillForm([
                'work_date' => '2026-11-04',
                'timing' => OvertimeTiming::AfterShift->value,
                'start_time' => '17:00',
                'end_time' => '19:00',
                'break_minutes' => 0,
                'location' => 'Gudang',
                'work_description' => 'Stock opname',
                'participant_ids' => [$this->operatorA->id],
            ])
            ->call('submit')
            ->assertHasNoFormErrors()
            ->assertNotified('SPL SPL/202611/0001 terkirim untuk 1 karyawan');

        Livewire::test(CreateOvertimeRequest::class)
            ->fillForm([
                'work_date' => '2026-11-04',
                'timing' => OvertimeTiming::AfterShift->value,
                'start_time' => '18:00',
                'end_time' => '20:00',
                'break_minutes' => 0,
                'location' => 'Gudang',
                'work_description' => 'Stock opname',
                'participant_ids' => [$this->operatorA->id],
            ])
            ->call('submit')
            ->assertNotified("{$this->operatorA->name} sudah ada di SPL/202611/0001 pada jam yang bertabrakan.");

        $request = OvertimeRequest::firstOrFail();
        $this->actingAs($this->manager->user)->get(OvertimeRequestResource::getUrl('view', ['record' => $request]))->assertOk()->assertSee('Stock opname');
        $this->actingAs($this->operatorB->user)->get(OvertimeRequestResource::getUrl('view', ['record' => $request]))->assertNotFound();
    }

    public function test_it_team_changes_meal_allowance_rules_from_the_panel(): void
    {
        $itTeam = User::factory()->create();
        $itTeam->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($itTeam);

        $delivery = Department::factory()->create(['name' => 'Delivery']);

        Livewire::test(OvertimeSettings::class)
            ->assertFormSet(['meal_excluded_department_ids' => [$delivery->id]])
            ->fillForm(['meal_allowance' => 20000, 'meal_min_minutes' => 120, 'meal_excluded_department_ids' => [$delivery->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$delivery->id], Setting::get('overtime.meal_excluded_department_ids'), 'Departemen disimpan dari menu Departemen, bukan dari ketikan nama.');
        $delivery->update(['name' => 'Pengiriman']);
        $deliveryHead = $this->employee(PositionLevel::Kepala, $this->manager, $delivery);
        $driver = $this->employee(PositionLevel::Staff, $deliveryHead, $delivery);
        $trip = $this->approved($this->service->submit($deliveryHead, $deliveryHead->user, $this->today(), OvertimeTiming::AfterShift, '17:00', '21:00', 0, 'Antar barang', 'Rute Tangerang', [$driver->id]));
        $this->attend($driver, '08:00', '21:00');
        $this->assertSame(0, $this->participant($trip, $driver)->meal_allowance, 'Departemen yang diganti namanya tetap tanpa uang makan.');

        $request = $this->approved($this->submitAfterShift([$this->operatorA]));
        $this->attend($this->operatorA, '08:00', '19:00');

        $this->assertSame(20000, $this->participant($request, $this->operatorA)->meal_allowance, '120 menit sudah dapat uang makan baru.');
    }

    public function test_head_uses_the_phone_api_to_submit_and_the_manager_approves(): void
    {
        $this->head->user->device()->create(['device_id' => 'hp-kepala']);
        $this->actingAs($this->head->user, 'sanctum')->withHeader('X-Device-Id', 'hp-kepala');

        $this->getJson(route('api.v1.overtime.participants'))->assertOk()->assertJsonCount(3, 'data');

        $id = $this->postJson(route('api.v1.overtime.store'), [
            'work_date' => '2026-11-04', 'timing' => 'setelah_shift', 'start_time' => '17:00', 'end_time' => '19:30',
            'work_description' => 'Bongkar kontainer', 'location' => 'Gudang 1', 'participant_ids' => [$this->operatorA->id],
        ])->assertCreated()->assertJsonPath('data.code', 'SPL/202611/0001')->json('data.id');

        $this->getJson(route('api.v1.overtime.index'))->assertOk()->assertJsonPath('data.0.participants.0.employee.id', $this->operatorA->id);

        $this->manager->user->device()->create(['device_id' => 'hp-manager']);
        $this->actingAs($this->manager->user, 'sanctum')->withHeader('X-Device-Id', 'hp-manager');

        $stepId = $this->getJson(route('api.v1.approvals.index'))->assertOk()
            ->assertJsonPath('data.0.subject.kind', 'lembur')
            ->json('data.0.id');

        $this->postJson(route('api.v1.approvals.approve', $stepId))->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.status', 'menunggu');
    }

    /**
     * @param  list<Employee>  $participants
     */
    public function test_people_added_before_anyone_approves_simply_join_the_spl_approval(): void
    {
        $request = $this->submitAfterShift([$this->operatorA]);

        $added = $this->service->addParticipants($request, $this->head->user, [$this->operatorB->id], 'Order mendadak, butuh 1 orang lagi');

        $this->assertNull($added->first()->addition_status);
        $this->approved($request);
        $this->attend($this->operatorB, '08:00', '19:00');

        $this->assertSame(2, $this->participant($request->refresh(), $this->operatorB)->paid_hours);
        Notification::assertNotSentTo($this->manager->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'Tambahan'));
    }

    public function test_people_added_to_an_approved_spl_need_one_quick_approval_before_they_are_paid(): void
    {
        $request = $this->approved($this->submitAfterShift([$this->operatorA]));
        CarbonImmutable::setTestNow('2026-11-04 16:45:00');
        $this->attend($this->operatorB, '08:00', '19:00');

        $this->service->addParticipants($request, $this->head->user, [$this->operatorB->id], 'Truk ekspor datang telat');
        $participant = $this->participant($request, $this->operatorB);

        $this->assertSame(OvertimeAdditionStatus::Pending, $participant->addition_status);
        $this->assertSame(0, $participant->paid_hours);
        $this->assertSame(0.0, OvertimeParticipant::totalsFor($this->operatorB->id, $this->today(), $this->today())['weighted_hours']);
        Notification::assertSentTo($this->manager->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'Tambahan peserta lembur'));
        $this->assertFalse($this->service->canDecideAdditions($request, $this->operatorA->user));
        $this->assertTrue($this->service->canDecideAdditions($request, $this->manager->user));

        $this->service->decideAdditions($request, $this->manager->user, [$participant->id], true);

        $participant->refresh();
        $this->assertSame(OvertimeAdditionStatus::Approved, $participant->addition_status);
        $this->assertSame(2, $participant->paid_hours);
        $this->assertGreaterThan(0, OvertimeParticipant::totalsFor($this->operatorB->id, $this->today(), $this->today())['weighted_hours']);
        Notification::assertSentTo($this->operatorB->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'ditambahkan'));
    }

    public function test_rejected_additions_are_never_paid_and_the_rules_still_apply(): void
    {
        $request = $this->approved($this->submitAfterShift([$this->operatorA]));
        $this->attend($this->operatorB, '08:00', '19:00');

        $this->assertRefused(fn () => $this->service->addParticipants($request, $this->operatorA->user, [$this->operatorB->id], 'Mau ikut lembur'), 'pemohon SPL atau HRD');
        $this->assertRefused(fn () => $this->service->addParticipants($request, $this->head->user, [$this->operatorB->id], ''), 'Alasan');
        $this->assertRefused(fn () => $this->service->addParticipants($request, $this->head->user, [$this->operatorA->id], 'Tambah orang'), 'sudah tercantum');
        $outsider = $this->employee(PositionLevel::Staff, null, Department::factory()->create(['name' => 'Gudang']));
        $this->assertRefused(fn () => $this->service->addParticipants($request, $this->head->user, [$outsider->id], 'Tambah orang'), 'departemen Anda');

        $this->service->addParticipants($request, $this->head->user, [$this->operatorB->id], 'Truk ekspor datang telat');
        $participant = $this->participant($request, $this->operatorB);
        $this->assertRefused(fn () => $this->service->decideAdditions($request, $this->hrdUser, [$participant->id], false, ''), 'Alasan penolakan');
        $this->service->decideAdditions($request, $this->hrdUser, [$participant->id], false, 'Kuota lembur bulan ini habis');

        $this->assertSame(OvertimeAdditionStatus::Rejected, $participant->refresh()->addition_status);
        $this->assertSame(0, $participant->paid_hours);
        $this->assertSame(0, OvertimeCostReport::query()->where('overtime_participants.employee_id', $this->operatorB->id)->count());

        CarbonImmutable::setTestNow('2026-11-04 20:30:00');
        $this->assertFalse($this->service->canAddParticipants($request->refresh(), $this->head->user));
    }

    public function test_head_adds_and_manager_approves_extra_people_from_the_phone_and_the_web(): void
    {
        $request = $this->approved($this->submitAfterShift([$this->operatorA]));
        $this->head->user->device()->create(['device_id' => 'hp-kepala']);
        $this->manager->user->device()->create(['device_id' => 'hp-manager']);

        $this->actingAs($this->head->user, 'sanctum')->withHeader('X-Device-Id', 'hp-kepala')
            ->getJson('/api/v1/overtime/participants?overtime_request_id='.$request->id)
            ->assertOk()
            ->assertJsonMissing(['nik' => $this->operatorA->nik])
            ->assertJsonFragment(['nik' => $this->operatorB->nik]);

        $this->actingAs($this->head->user, 'sanctum')->withHeader('X-Device-Id', 'hp-kepala')
            ->postJson("/api/v1/overtime/{$request->id}/participants", ['employee_ids' => [$this->operatorB->id]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.reason.0', 'Alasan penambahan wajib diisi.');

        $this->actingAs($this->head->user, 'sanctum')->withHeader('X-Device-Id', 'hp-kepala')
            ->postJson("/api/v1/overtime/{$request->id}/participants", ['employee_ids' => [$this->operatorB->id], 'reason' => 'Truk ekspor datang telat'])
            ->assertOk()
            ->assertJsonPath('data.can_add_participants', true)
            ->assertJsonPath('data.participants.1.addition_status', 'menunggu');

        $participant = $this->participant($request, $this->operatorB);
        $this->actingAs($this->manager->user, 'web');
        Livewire::test(ViewOvertimeRequest::class, ['record' => $request->getRouteKey()])
            ->assertActionVisible('approveOvertimeAdditions')
            ->assertActionHidden('addOvertimeParticipants');

        $this->actingAs($this->manager->user, 'sanctum')->withHeader('X-Device-Id', 'hp-manager')
            ->getJson('/api/v1/overtime/additions')
            ->assertOk()
            ->assertJsonPath('data.0.code', $request->code)
            ->assertJsonPath('data.0.can_decide_additions', true);

        $this->actingAs($this->manager->user, 'sanctum')->withHeader('X-Device-Id', 'hp-manager')
            ->postJson("/api/v1/overtime/{$request->id}/additions/approve", ['participant_ids' => [$participant->id]])
            ->assertOk()
            ->assertJsonPath('data.participants.1.addition_status', 'disetujui');

        $this->actingAs($this->hrdUser, 'web');
        Livewire::test(ViewOvertimeRequest::class, ['record' => $request->getRouteKey()])
            ->assertActionVisible('addOvertimeParticipants')
            ->assertActionHidden('approveOvertimeAdditions');
    }

    private function submitAfterShift(array $participants): OvertimeRequest
    {
        return $this->service->submit($this->head, $this->head->user, $this->today(), OvertimeTiming::AfterShift, '17:00', '20:00', 0, 'Kejar order ekspor', 'Lini produksi 2', array_map(fn (Employee $employee): int => $employee->id, $participants));
    }

    private function submit(OvertimeTiming $timing, string $start, string $end, ?CarbonImmutable $date = null): OvertimeRequest
    {
        return $this->service->submit($this->head, $this->head->user, $date ?? $this->today(), $timing, $start, $end, 0, 'Kejar order ekspor', 'Lini produksi 2', [$this->operatorA->id]);
    }

    private function approved(OvertimeRequest $request): OvertimeRequest
    {
        $this->workflow->approve($request->currentStep(), $this->manager->user);
        $this->workflow->approve($request->refresh()->currentStep(), $this->hrdUser);

        return $request->refresh();
    }

    private function attend(Employee $employee, string $in, string $out, string $date = '2026-11-04'): void
    {
        Attendance::create([
            'employee_id' => $employee->id,
            'work_date' => $date,
            'shift_id' => $this->shift->id,
            'check_in_at' => "{$date} {$in}:00",
            'check_out_at' => CarbonImmutable::parse("{$date} {$out}:00"),
            'status' => AttendanceStatus::Present,
        ]);
    }

    private function participant(OvertimeRequest $request, Employee $employee): OvertimeParticipant
    {
        return $request->participants()->where('employee_id', $employee->id)->firstOrFail();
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
            'department_id' => ($department ?? $this->production)->id,
            'position_id' => Position::factory()->level($level),
            'shift_id' => $this->shift->id,
            'supervisor_id' => $supervisor?->id,
        ]);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-11-04');
    }
}
