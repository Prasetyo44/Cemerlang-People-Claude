<?php

namespace Tests\Feature\Api;

use App\Enums\PositionLevel;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Notifikasi dikirim langsung (tanpa antrean) supaya muncul di lonceng web dan aplikasi Android
 * walau server demo tidak menjalankan queue worker.
 */
class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private Employee $manager;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 08:30:00');
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->manager = Employee::factory()->create(['user_id' => User::factory(), 'position_id' => Position::factory()->level(PositionLevel::Manager)]);
        $this->staff = Employee::factory()->create(['user_id' => User::factory(), 'supervisor_id' => $this->manager->id]);
        LeaveBalance::create(['employee_id' => $this->staff->id, 'year' => 2026, 'entitled_days' => 12]);

        $this->staff->user->device()->create(['device_id' => 'hp-staf']);
        $this->manager->user->device()->create(['device_id' => 'hp-atasan']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_approver_and_requester_see_each_step_on_the_phone(): void
    {
        $this->as($this->staff, 'hp-staf')->postJson(route('api.v1.requests.absence'), [
            'leave_type_id' => LeaveType::factory()->create()->id, 'start_date' => '2026-11-09', 'end_date' => '2026-11-10', 'reason' => 'Mudik',
        ])->assertCreated();

        $this->as($this->manager, 'hp-atasan')->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.screen', 'approvals')
            ->assertJsonPath('data.0.is_read', false);

        $stepId = $this->getJson(route('api.v1.approvals.index'))->json('data.0.id');
        $this->postJson(route('api.v1.approvals.reject', $stepId), ['note' => 'Jadwal produksi padat'])->assertOk();

        $notificationId = $this->as($this->staff, 'hp-staf')->getJson(route('api.v1.notifications.index'))
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.screen', 'requests')
            ->assertJsonPath('data.0.status', 'danger')
            ->assertJsonPath('data.0.title', fn (string $title): bool => str_contains($title, 'Ditolak'))
            ->json('data.0.id');

        $this->postJson(route('api.v1.notifications.read', $notificationId))->assertOk()->assertJson(['unread_count' => 0]);
        $this->getJson(route('api.v1.notifications.index'))->assertJsonPath('data.0.is_read', true);
    }

    public function test_users_only_reach_their_own_notifications(): void
    {
        $this->as($this->staff, 'hp-staf')->postJson(route('api.v1.requests.absence'), [
            'leave_type_id' => LeaveType::factory()->create()->id, 'start_date' => '2026-11-09', 'end_date' => '2026-11-09', 'reason' => 'Mudik',
        ])->assertCreated();

        $managerNotification = $this->manager->user->notifications()->sole();

        $this->postJson(route('api.v1.notifications.read', $managerNotification->id))->assertNotFound();
        $this->assertNull($managerNotification->refresh()->read_at);

        $this->as($this->manager, 'hp-atasan')->postJson(route('api.v1.notifications.read-all'))->assertOk();
        $this->assertNotNull($managerNotification->refresh()->read_at);
    }

    private function as(Employee $employee, string $deviceId): static
    {
        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', $deviceId);
    }
}
