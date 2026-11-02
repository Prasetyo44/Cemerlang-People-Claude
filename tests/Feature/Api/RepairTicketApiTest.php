<?php

namespace Tests\Feature\Api;

use App\Enums\PositionLevel;
use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RepairTicketStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RepairTicketApiTest extends TestCase
{
    use RefreshDatabase;

    private Employee $head;

    private Employee $staff;

    private Employee $technician;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $production = Department::factory()->create(['name' => 'Produksi']);
        $maintenance = Department::factory()->create(['name' => 'Maintenance']);
        $this->head = $this->employee(PositionLevel::Kepala, $production);
        $this->staff = $this->employee(PositionLevel::Staff, $production);
        $this->technician = $this->employee(PositionLevel::Staff, $maintenance);
        $this->technician->user->assignRole(User::ROLE_MAINTENANCE);
    }

    public function test_technician_handles_a_ticket_from_the_phone_and_the_requester_verifies(): void
    {
        $this->asEmployee($this->head)->getJson(route('api.v1.repairs.options'))
            ->assertOk()
            ->assertJsonPath('can_submit', true)
            ->assertJsonPath('is_technician', false)
            ->assertJsonPath('technicians.0.id', $this->technician->id);

        $ticketId = $this->asEmployee($this->head)
            ->post(route('api.v1.repairs.store'), [...$this->ticketData(), 'photos' => [UploadedFile::fake()->image('rusak.jpg')]], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', RepairTicketStatus::New->value)
            ->assertJsonPath('data.photo_count', 1)
            ->json('data.id');

        $this->asEmployee($this->technician)->getJson(route('api.v1.repairs.index'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $ticketId)
            ->assertJsonPath('data.0.can.assess', true);

        $this->asEmployee($this->technician)->postJson(route('api.v1.repairs.assess', $ticketId), [
            'method' => RepairMethod::InHouse->value,
            'diagnosis' => 'Bearing motor aus dan kering.',
            'plan' => 'Ganti bearing lalu uji putaran.',
            'pic_employee_id' => $this->technician->id,
            'target_date' => today()->addDays(2)->toDateString(),
        ])->assertOk()->assertJsonPath('data.status', RepairTicketStatus::InProgress->value)->assertJsonPath('data.can.work', true);

        $this->asEmployee($this->technician)
            ->post(route('api.v1.repairs.progress', $ticketId), ['note' => 'Bearing dilepas', 'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.photo_count', 3);

        $this->asEmployee($this->technician)->postJson(route('api.v1.repairs.complete', $ticketId), [
            'work_done' => 'Mengganti bearing motor mixer',
            'test_result' => 'Mixer berputar stabil 30 menit',
            'actual_cost' => 450000,
        ])->assertOk()->assertJsonPath('data.status', RepairTicketStatus::AwaitingVerification->value);

        $this->asEmployee($this->head)->getJson(route('api.v1.repairs.show', $ticketId))
            ->assertOk()
            ->assertJsonPath('data.can.verify', true)
            ->assertJsonFragment(['note' => 'Bearing dilepas · 2 foto']);

        $this->asEmployee($this->head)->postJson(route('api.v1.repairs.verify', $ticketId), ['accepted' => true, 'note' => 'Sudah normal'])
            ->assertOk()
            ->assertJsonPath('data.status', RepairTicketStatus::Done->value);
    }

    public function test_staff_cannot_report_or_open_other_departments_tickets(): void
    {
        $this->asEmployee($this->staff)->getJson(route('api.v1.repairs.options'))->assertOk()->assertJsonPath('can_submit', false);
        $this->asEmployee($this->staff)->postJson(route('api.v1.repairs.store'), $this->ticketData())->assertUnprocessable();

        $otherHead = $this->employee(PositionLevel::Kepala, Department::factory()->create());
        $ticket = $this->asEmployee($otherHead)->postJson(route('api.v1.repairs.store'), $this->ticketData())->assertCreated()->json('data.id');
        $this->asEmployee($this->staff)->getJson(route('api.v1.repairs.show', $ticket))->assertForbidden();
    }

    public function test_only_the_pic_can_add_progress(): void
    {
        $ticket = $this->asEmployee($this->head)->postJson(route('api.v1.repairs.store'), $this->ticketData())->assertCreated()->json('data.id');

        $this->asEmployee($this->head)->postJson(route('api.v1.repairs.progress', $ticket), ['note' => 'Saya coba'])
            ->assertUnprocessable()
            ->assertJsonStructure(['message']);
    }

    public function test_requester_edits_and_cancels_a_new_report_from_the_phone(): void
    {
        $ticket = $this->asEmployee($this->head)->postJson(route('api.v1.repairs.store'), $this->ticketData())
            ->assertCreated()->assertJsonPath('data.can.edit', true)->json('data.id');

        $this->asEmployee($this->head)
            ->post(route('api.v1.repairs.update', $ticket), [...$this->ticketData(), 'asset_name' => 'Mixer tinta 300 L', 'photos' => [UploadedFile::fake()->image('baru.jpg')]], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.asset_name', 'Mixer tinta 300 L')
            ->assertJsonPath('data.photo_count', 1)
            ->assertJsonFragment(['action' => 'Laporan diubah']);

        $this->asEmployee($this->staff)->postJson(route('api.v1.repairs.update', $ticket), $this->ticketData())->assertUnprocessable();

        $this->asEmployee($this->head)->postJson(route('api.v1.repairs.cancel', $ticket), ['note' => 'Ternyata sudah normal'])
            ->assertOk()->assertJsonPath('data.status', RepairTicketStatus::Cancelled->value)->assertJsonPath('data.can.edit', false);
        $this->asEmployee($this->head)->postJson(route('api.v1.repairs.update', $ticket), $this->ticketData())->assertUnprocessable();
    }

    public function test_technician_reports_on_behalf_of_the_area_head_and_can_still_be_the_pic(): void
    {
        $this->asEmployee($this->technician)->getJson(route('api.v1.repairs.options'))
            ->assertOk()->assertJsonPath('can_submit_for_others', true)->assertJsonFragment(['id' => $this->head->id]);
        $this->asEmployee($this->head)->getJson(route('api.v1.repairs.options'))->assertJsonPath('can_submit_for_others', false)->assertJsonPath('requesters', []);

        $ticket = $this->asEmployee($this->technician)->postJson(route('api.v1.repairs.store'), [...$this->ticketData(), 'requester_employee_id' => $this->head->id])
            ->assertCreated()
            ->assertJsonPath('data.requester_employee_id', $this->head->id)
            ->assertJsonPath('data.can.edit', true)
            ->json('data.id');

        $this->asEmployee($this->technician)->postJson(route('api.v1.repairs.assess', $ticket), [
            'method' => RepairMethod::InHouse->value,
            'diagnosis' => 'Bearing motor aus dan kering.',
            'plan' => 'Ganti bearing lalu uji putaran.',
            'pic_employee_id' => $this->technician->id,
            'target_date' => today()->addDay()->toDateString(),
        ])->assertOk()->assertJsonPath('data.can.edit', false);

        $this->asEmployee($this->head)->postJson(route('api.v1.repairs.store'), [...$this->ticketData(), 'requester_employee_id' => $this->staff->id])
            ->assertUnprocessable();
    }

    private function employee(PositionLevel $level, Department $department): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
        ]);
    }

    private function asEmployee(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function ticketData(): array
    {
        return [
            'asset_type' => RepairAssetType::Machine->value,
            'asset_name' => 'Mixer tinta 200 L',
            'asset_code' => 'MSN-03',
            'location' => 'Lantai produksi',
            'incident_date' => today()->toDateString(),
            'priority' => RepairPriority::High->value,
            'asset_condition' => RepairAssetCondition::Limited->value,
            'description' => 'Motor berbunyi keras dan putaran tidak stabil.',
            'impact' => 'Produksi tertunda',
            'contact' => 'Ext. 214',
        ];
    }
}
