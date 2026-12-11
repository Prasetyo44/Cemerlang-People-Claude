<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\GeneralSettings;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReimbursementService;
use Carbon\CarbonImmutable;
use Database\Seeders\ApprovalRuleSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReimbursementLimitTest extends TestCase
{
    use RefreshDatabase;

    private ReimbursementService $service;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        Notification::fake();
        Storage::fake('local');
        $this->seed([RoleSeeder::class, ApprovalRuleSeeder::class]);

        $this->service = app(ReimbursementService::class);
        $department = Department::factory()->create(['name' => 'Sales']);
        $manager = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level(PositionLevel::GeneralManager),
        ]);
        $head = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level(PositionLevel::Kepala),
            'supervisor_id' => $manager->id,
        ]);
        $this->staff = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level(PositionLevel::Staff),
            'supervisor_id' => $head->id,
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_zero_limit_means_no_limit(): void
    {
        $this->submit(5_000_000);

        $this->assertSame(['year' => 2026, 'limit' => null, 'used' => 5_000_000, 'remaining' => null], ReimbursementService::limitSummary($this->staff));
    }

    public function test_claim_over_the_remaining_limit_is_refused(): void
    {
        $this->setLimit(PositionLevel::Staff, 1_000_000);

        $this->submit(700_000);

        try {
            $this->submit(400_000);
            $this->fail('Klaim melebihi plafon seharusnya ditolak.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Melebihi plafon reimbursement 2026', $exception->getMessage());
            $this->assertStringContainsString('sisa Rp 300.000', $exception->getMessage());
        }

        $this->submit(300_000);
        $this->assertSame(0, ReimbursementService::limitSummary($this->staff)['remaining']);
    }

    public function test_cancelled_claims_and_last_year_do_not_use_the_limit(): void
    {
        $this->setLimit(PositionLevel::Staff, 1_000_000);

        $old = $this->submit(900_000);
        $old->forceFill(['created_at' => '2025-12-20 10:00:00'])->save();

        $cancelled = $this->submit(900_000);
        $this->service->cancel($cancelled, $this->staff->user, 'Salah input');

        $this->submit(1_000_000);
        $this->assertSame(1_000_000, ReimbursementService::usedInYear($this->staff, 2026));
    }

    public function test_phone_list_shows_the_remaining_limit(): void
    {
        $this->setLimit(PositionLevel::Staff, 2_000_000);
        $this->submit(500_000);
        $this->staff->user->device()->create(['device_id' => 'hp-staff']);

        $this->actingAs($this->staff->user, 'sanctum')->withHeader('X-Device-Id', 'hp-staff')
            ->getJson(route('api.v1.reimbursements.index'))
            ->assertOk()
            ->assertJsonPath('limit.limit', 2_000_000)
            ->assertJsonPath('limit.remaining', 1_500_000);
    }

    public function test_it_sets_the_limit_per_level(): void
    {
        $it = User::factory()->create();
        $it->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($it);

        Livewire::test(GeneralSettings::class)
            ->set('data.reimbursement_annual_limits.level_'.PositionLevel::Staff->value, 3_000_000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(3_000_000, (int) Setting::get('reimbursement.annual_limits')[PositionLevel::Staff->value]);
        $this->assertSame(3_000_000, ReimbursementService::annualLimit($this->staff));
    }

    private function setLimit(PositionLevel $level, int $amount): void
    {
        $limits = (array) Setting::get('reimbursement.annual_limits');
        $limits[$level->value] = $amount;
        Setting::put('reimbursement.annual_limits', $limits);
    }

    private function submit(int $amount): Reimbursement
    {
        return $this->service->submit($this->staff, $this->staff->user, 'Kunjungan customer', [
            ['expense_date' => '2026-11-03', 'description' => 'Bensin', 'amount' => $amount, 'receipts' => [UploadedFile::fake()->image('bensin.jpg')]],
        ]);
    }
}
