<?php

namespace Tests\Feature\Api;

use App\Enums\AttendanceStatus;
use App\Enums\PositionLevel;
use App\Enums\VisitOutcome;
use App\Models\Attendance;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ringkasan tim dan pantauan sales untuk atasan dan Direksi di aplikasi Android.
 */
class ManagerOverviewApiTest extends TestCase
{
    use RefreshDatabase;

    private Department $industry;

    private Employee $director;

    private Employee $head;

    private Employee $sales;

    private Employee $idle;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 15:00:00');
        $this->seed(RoleSeeder::class);

        $this->industry = Department::factory()->create(['name' => 'Sales Industri', 'is_sales_team' => true]);
        $this->director = $this->employee(PositionLevel::GeneralManager, null, Department::factory()->create());
        $this->director->user->assignRole(User::ROLE_DIRECTOR);
        $this->head = $this->employee(PositionLevel::Kepala, $this->director);
        $this->sales = $this->employee(PositionLevel::Staff, $this->head);
        $this->idle = $this->employee(PositionLevel::Staff, $this->head);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_head_sees_team_attendance_and_staff_cannot(): void
    {
        Attendance::factory()->create(['employee_id' => $this->sales->id, 'work_date' => '2026-11-04', 'status' => AttendanceStatus::Late, 'check_in_at' => '2026-11-04 08:20:00']);

        $this->asEmployee($this->sales)->getJson(route('api.v1.me'))->assertJsonPath('data.can_view_team', false)->assertJsonPath('data.can_view_sales', false);
        $this->asEmployee($this->sales)->getJson(route('api.v1.overview.team'))->assertForbidden();
        $this->asEmployee($this->sales)->getJson(route('api.v1.overview.sales'))->assertForbidden();

        $this->asEmployee($this->head)->getJson(route('api.v1.me'))->assertJsonPath('data.can_view_team', true)->assertJsonPath('data.can_view_sales', true);
        $this->asEmployee($this->head)->getJson(route('api.v1.overview.team'))
            ->assertOk()
            ->assertJsonPath('scope', 'Tim Anda')
            ->assertJsonPath('attendance.total', 2)
            ->assertJsonPath('attendance.late', 1)
            ->assertJsonPath('late_people.0.time', '08:20')
            ->assertJsonPath('not_yet_people.0.name', $this->idle->name)
            ->assertJsonPath('company', null);

        $this->asEmployee($this->director)->getJson(route('api.v1.overview.team'))
            ->assertOk()->assertJsonPath('scope', 'Seluruh karyawan')->assertJsonPath('company.outside_now', 0);
    }

    public function test_director_follows_sales_visits_per_team(): void
    {
        CustomerVisit::factory()->create(['employee_id' => $this->sales->id, 'outcome' => VisitOutcome::Ordered, 'captured_at' => '2026-11-04 09:10:00', 'customer_name' => 'PT Kemasan Prima']);

        $this->asEmployee($this->director)->getJson(route('api.v1.overview.sales', ['date' => '2026-11-04']))
            ->assertOk()
            ->assertJsonPath('teams.0.name', 'Sales Industri')
            ->assertJsonPath('stats.visits', 1)
            ->assertJsonPath('stats.orders', 1)
            ->assertJsonPath('rows.0.name', $this->idle->name)
            ->assertJsonPath('rows.1.last_customer', 'PT Kemasan Prima');
    }

    private function employee(PositionLevel $level, ?Employee $supervisor, ?Department $department = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => ($department ?? $this->industry)->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }

    private function asEmployee(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }
}
