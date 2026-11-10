<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EmploymentType;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\CollectiveLeaves\Pages\ManageCollectiveLeaves;
use App\Filament\Resources\CollectiveLeaves\Pages\ViewCollectiveLeave;
use App\Filament\Resources\CollectiveLeaves\RelationManagers\RequestsRelationManager;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\CollectiveLeave;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\CollectiveLeaveService;
use App\Services\EmployeeRequestService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class CollectiveLeaveTest extends TestCase
{
    use RefreshDatabase;

    private CollectiveLeaveService $service;

    private User $hrd;

    private Employee $office;

    private Employee $sixDayWorker;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 09:00:00');
        Notification::fake();
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class, LeaveTypeSeeder::class]);
        $this->service = app(CollectiveLeaveService::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->withBalance(Employee::factory()->create(['user_id' => $this->hrd->id]), 12);

        $this->office = $this->withBalance(Employee::factory()->create(['user_id' => User::factory(), 'supervisor_id' => $this->hrd->employee->id]), 12);
        $this->sixDayWorker = $this->withBalance(Employee::factory()->create([
            'user_id' => User::factory(),
            'shift_id' => Shift::factory()->state(['work_days' => [1, 2, 3, 4, 5, 6]]),
        ]), 12);
        Employee::factory()->create(['employment_type' => EmploymentType::DailyWorker]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_balance_is_deducted_per_work_day_and_the_leave_is_recorded(): void
    {
        // Sabtu bawaannya selalu lembur; di sini perusahaan mengizinkan shift 6 hari (hanya Minggu yang selalu lembur).
        Setting::put('attendance.overtime_only_weekdays', [0]);
        $plan = $this->service->create('Natal 2026', ['2026-12-26', '2026-12-24'], $this->hrd);

        $this->assertSame(['2026-12-24', '2026-12-26'], $plan->dates);
        $this->assertSame(1.0, $this->usedDays($this->office), 'Sabtu bukan hari kerja karyawan kantor.');
        $this->assertSame(2.0, $this->usedDays($this->sixDayWorker), 'Karyawan 6 hari kerja terpotong dua hari.');
        $this->assertSame(4, $plan->requests()->count(), 'HRD 1 hari, kantor 1 hari, 6 hari kerja 2 hari; harian lepas tidak ikut.');
        $this->assertSame(0, EmployeeRequest::query()->whereNot('status', RequestStatus::Approved)->count());

        $attendance = Attendance::query()->where('employee_id', $this->office->id)->sole();
        $this->assertSame('2026-12-24', $attendance->work_date->toDateString());
        $this->assertSame(AttendanceStatus::Leave, $attendance->status);

        $this->assertSame(2, Holiday::query()->where('collective_leave_id', $plan->id)->where('is_collective_leave', true)->count());
        $this->assertSame('Cuti bersama: Natal 2026', Announcement::query()->sole()->title);
    }

    public function test_a_day_already_on_leave_is_not_charged_twice(): void
    {
        app(EmployeeRequestService::class)->submitAbsence(
            $this->office, LeaveType::query()->where('code', 'CT')->sole(),
            CarbonImmutable::parse('2026-12-23'), CarbonImmutable::parse('2026-12-24'), 'Pulang kampung', $this->office->user,
        );

        $this->service->create('Natal 2026', ['2026-12-24'], $this->hrd, announce: false);

        $this->assertSame(0, EmployeeRequest::query()->where('employee_id', $this->office->id)->whereNotNull('collective_leave_id')->count());
        $this->assertSame(0, Announcement::query()->count());
    }

    public function test_plan_is_refused_when_someone_lacks_balance_and_nothing_is_saved(): void
    {
        LeaveBalance::query()->where('employee_id', $this->office->id)->update(['entitled_days' => 0]);

        try {
            $this->service->create('Natal 2026', ['2026-12-24'], $this->hrd);
            $this->fail('Seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString("{$this->office->name} (sisa 0 hari)", $exception->getMessage());
        }

        $this->assertSame(0, CollectiveLeave::query()->count());
        $this->assertSame(0, EmployeeRequest::query()->count());
        $this->assertSame(0, Holiday::query()->count());
    }

    public function test_dates_must_be_upcoming_in_one_year_and_not_already_a_holiday(): void
    {
        Holiday::factory()->create(['date' => '2026-12-25', 'name' => 'Hari Raya Natal']);

        foreach ([
            [['2026-11-04'], 'setelah hari ini'],
            [['2026-12-31', '2027-01-02'], 'satu tahun'],
            [['2026-12-24', '2026-12-25'], 'Hari Raya Natal'],
            [[], 'Pilih 1 sampai'],
        ] as [$dates, $message]) {
            try {
                $this->service->create('Uji', $dates, $this->hrd);
                $this->fail("Seharusnya ditolak: {$message}");
            } catch (BusinessRuleException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    public function test_cancelling_returns_the_balance_until_the_plan_starts(): void
    {
        $plan = $this->service->create('Natal 2026', ['2026-12-24', '2026-12-26'], $this->hrd);

        $this->service->cancel($plan, $this->hrd, 'Libur diganti pemerintah');

        $this->assertSame(0.0, $this->usedDays($this->office));
        $this->assertSame(0.0, $this->usedDays($this->sixDayWorker));
        $this->assertSame(0, $plan->requests()->where('status', RequestStatus::Approved)->count());
        $this->assertSame(0, Attendance::query()->count());
        $this->assertSame(0, Holiday::query()->count());
        $this->assertTrue($plan->refresh()->isCancelled());

        $started = $this->service->create('Tahun baru', ['2026-12-31'], $this->hrd);
        CarbonImmutable::setTestNow('2026-12-31 08:00:00');

        $this->expectException(BusinessRuleException::class);
        $this->service->cancel($started, $this->hrd, 'Terlambat');
    }

    public function test_hrd_creates_and_cancels_from_the_panel(): void
    {
        $this->actingAs($this->hrd);

        Livewire::test(ManageCollectiveLeaves::class)
            ->callAction('create', data: ['name' => 'Natal 2026', 'dates' => [['date' => '2026-12-24']], 'announce' => false])
            ->assertHasNoActionErrors()
            ->assertNotified('Cuti bersama disimpan, saldo cuti karyawan sudah dipotong');

        $plan = CollectiveLeave::query()->sole();
        $this->assertSame(1.0, $this->usedDays($this->office));

        $this->get(ViewCollectiveLeave::getUrl(['record' => $plan]))->assertOk()->assertSee('Natal 2026');
        Livewire::test(RequestsRelationManager::class, ['ownerRecord' => $plan, 'pageClass' => ViewCollectiveLeave::class])
            ->assertCanSeeTableRecords($plan->requests);

        Livewire::test(ViewCollectiveLeave::class, ['record' => $plan->getRouteKey()])
            ->callAction('cancel', data: ['reason' => 'Batal'])
            ->assertHasNoActionErrors();

        $this->assertTrue($plan->refresh()->isCancelled());
        $this->assertSame(0.0, $this->usedDays($this->office));
    }

    public function test_staff_cannot_open_the_menu(): void
    {
        $this->actingAs($this->office->user);

        $this->get(ManageCollectiveLeaves::getUrl())->assertForbidden();
    }

    private function withBalance(Employee $employee, float $days): Employee
    {
        LeaveBalance::create(['employee_id' => $employee->id, 'year' => 2026, 'entitled_days' => $days]);

        return $employee;
    }

    private function usedDays(Employee $employee): float
    {
        return LeaveBalance::query()->where('employee_id', $employee->id)->where('year', 2026)->value('used_days');
    }
}
