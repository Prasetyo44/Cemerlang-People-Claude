<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Enums\EvaluationKind;
use App\Enums\EvaluationOutcome;
use App\Enums\EvaluationStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\EmployeeEvaluations\Pages\ListEmployeeEvaluations;
use App\Filament\Resources\EmployeeEvaluations\Pages\ViewEmployeeEvaluation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\EmployeeEvaluationService;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private User $director;

    private Employee $head;

    private Employee $newcomer;

    private Employee $contractor;

    private EmployeeEvaluationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 07:25:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(EmployeeEvaluationService::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->director = User::factory()->create();
        $this->director->assignRole(User::ROLE_DIRECTOR);

        $department = Department::factory()->create(['name' => 'QC']);
        $this->head = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level(PositionLevel::Kepala),
        ]);
        $this->newcomer = $this->staff($department, ['probation_end_date' => '2026-11-20', 'employment_type' => EmploymentType::Permanent]);
        $this->contractor = $this->staff($department, ['contract_end_date' => '2026-11-25', 'employment_type' => EmploymentType::Contract]);
        // Di luar jangka waktu: tidak dibuat.
        $this->staff($department, ['probation_end_date' => '2027-01-30']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_daily_job_creates_evaluations_for_the_supervisor_once(): void
    {
        Notification::fake();

        $this->artisan('evaluasi:buat')->assertSuccessful();
        $this->artisan('evaluasi:buat')->assertSuccessful();

        $this->assertSame(2, EmployeeEvaluation::query()->count());
        $probation = EmployeeEvaluation::query()->where('employee_id', $this->newcomer->id)->sole();
        $this->assertSame(EvaluationKind::Probation, $probation->kind);
        $this->assertSame($this->head->id, $probation->evaluator_id);
        $this->assertCount(6, $probation->criteria);
        $this->assertSame(EvaluationKind::ContractEnd, EmployeeEvaluation::query()->where('employee_id', $this->contractor->id)->sole()->kind);
        Notification::assertSentToTimes($this->head->user, ActivityNotice::class, 2);
    }

    public function test_supervisor_fills_and_director_extends_the_probation(): void
    {
        Notification::fake();
        $this->service->createDue();
        $evaluation = EmployeeEvaluation::query()->where('employee_id', $this->newcomer->id)->sole();

        $this->assertRefused(fn () => $this->service->submit($evaluation, $this->contractor->user, [4, 4, 4, 4, 4, 4], EvaluationOutcome::Pass, null, null, null), 'diisi oleh atasan langsung');
        $this->assertRefused(fn () => $this->service->submit($evaluation, $this->head->user, [4, 4, 4], EvaluationOutcome::Pass, null, null, null), 'semua kriteria');
        $this->assertRefused(fn () => $this->service->submit($evaluation, $this->head->user, [4, 4, 4, 4, 4, 4], EvaluationOutcome::RenewContract, 6, null, null), 'tidak cocok');
        $this->assertRefused(fn () => $this->service->submit($evaluation, $this->head->user, [2, 2, 2, 2, 2, 2], EvaluationOutcome::End, null, null, 'kurang'), 'alasannya');

        $this->service->submit($evaluation, $this->head->user, [3, 4, 3, 4, 3, 4], EvaluationOutcome::ExtendProbation, 2, 'Rajin', 'Masih sering salah input data QC');
        $evaluation->refresh();
        $this->assertSame(EvaluationStatus::AwaitingDecision, $evaluation->status);
        $this->assertSame('3.50', $evaluation->average);
        Notification::assertSentTo($this->director, ActivityNotice::class);

        $this->assertRefused(fn () => $this->service->decide($evaluation, $this->hrd, EvaluationOutcome::Pass, null, null), 'Direksi');
        $this->assertRefused(fn () => $this->service->decide($evaluation, $this->director, EvaluationOutcome::Pass, null, null), 'alasannya');

        $this->service->decide($evaluation, $this->director, EvaluationOutcome::ExtendProbation, 3, 'Beri waktu 3 bulan');
        $this->assertSame(EvaluationStatus::Decided, $evaluation->fresh()->status);
        $this->assertSame('2027-02-20', $this->newcomer->fresh()->probation_end_date->toDateString());
        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'Perpanjang masa percobaan 3 bulan'));
    }

    public function test_only_hrd_director_and_the_evaluator_see_it(): void
    {
        $this->service->createDue();
        $evaluation = EmployeeEvaluation::query()->where('employee_id', $this->newcomer->id)->sole();

        $this->actingAs($this->newcomer->user);
        $this->get(route('filament.admin.resources.evaluasi-karyawan.index'))->assertForbidden();
        $this->get(route('filament.admin.resources.evaluasi-karyawan.view', $evaluation))->assertNotFound();

        $this->actingAs($this->head->user);
        $this->get(route('filament.admin.resources.evaluasi-karyawan.view', $evaluation))->assertOk()->assertSee($this->newcomer->name);

        $this->actingAs($this->director);
        $this->get(route('filament.admin.resources.evaluasi-karyawan.index'))->assertOk()->assertSee($this->contractor->name);
    }

    public function test_web_flow_from_supervisor_to_director(): void
    {
        $this->actingAs($this->hrd);
        Livewire::test(ListEmployeeEvaluations::class)
            ->callAction('open', ['employee_id' => $this->contractor->id, 'kind' => EvaluationKind::ContractEnd->value, 'due_date' => '2026-11-25'])
            ->assertHasNoActionErrors();
        $evaluation = EmployeeEvaluation::query()->sole();

        $this->actingAs($this->head->user);
        Livewire::test(ViewEmployeeEvaluation::class, ['record' => $evaluation->id])
            ->assertActionHidden('decide')
            ->callAction('fill', [
                'scores' => [5, 5, 4, 4, 5, 5],
                'strengths' => 'Teliti dan cepat',
                'recommendation' => EvaluationOutcome::MakePermanent->value,
            ])
            ->assertHasNoActionErrors();
        $this->assertSame(EvaluationOutcome::MakePermanent, $evaluation->fresh()->recommendation);

        $this->actingAs($this->director);
        Livewire::test(ViewEmployeeEvaluation::class, ['record' => $evaluation->id])
            ->callAction('decide', ['decision' => EvaluationOutcome::MakePermanent->value])
            ->assertHasNoActionErrors();
        $this->assertSame(EvaluationOutcome::MakePermanent, $evaluation->fresh()->decision);
    }

    public function test_supervisor_fills_from_the_phone_and_feature_switch(): void
    {
        $this->service->createDue();
        $evaluation = EmployeeEvaluation::query()->where('employee_id', $this->contractor->id)->sole();
        $this->head->user->device()->create(['device_id' => 'hp-head']);
        $phone = fn () => $this->actingAs($this->head->user, 'sanctum')->withHeader('X-Device-Id', 'hp-head');

        $phone()->getJson(route('api.v1.evaluations.tasks'))->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.employee', $this->newcomer->name)
            ->assertJsonPath('data.1.outcomes.0.value', EvaluationOutcome::RenewContract->value);

        $phone()->postJson(route('api.v1.evaluations.submit', $evaluation), [
            'scores' => [4, 4, 4, 4, 4, 4], 'recommendation' => EvaluationOutcome::RenewContract->value, 'months' => 12,
        ])->assertOk()->assertJsonPath('data.recommendation_label', 'Perpanjang kontrak 12 bulan');

        $phone()->getJson(route('api.v1.evaluations.tasks'))->assertJsonCount(1, 'data')->assertJsonCount(1, 'done');

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['evaluations'])));
        $phone()->getJson(route('api.v1.evaluations.tasks'))->assertForbidden();
        $this->artisan('evaluasi:buat')->expectsOutputToContain('dimatikan')->assertSuccessful();
    }

    public function test_it_changes_lead_days_and_criteria(): void
    {
        $it = User::factory()->create();
        $it->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($it);

        Livewire::test(GeneralSettings::class)
            ->set('data.evaluation_lead_days', 30)
            ->set('data.evaluation_criteria', "Kualitas kerja\n\nKedisiplinan\nKerja sama")
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(30, Setting::get('evaluation.lead_days'));
        $this->assertSame(['Kualitas kerja', 'Kedisiplinan', 'Kerja sama'], EmployeeEvaluationService::criteria());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function staff(Department $department, array $attributes): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level(PositionLevel::Staff),
            'supervisor_id' => $this->head->id,
            ...$attributes,
        ]);
    }

    private function assertRefused(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak: '.$message);
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
