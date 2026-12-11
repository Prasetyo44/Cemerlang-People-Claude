<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Enums\PositionLevel;
use App\Enums\TrainingAttendance;
use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Trainings\Pages\ListTrainings;
use App\Filament\Resources\Trainings\Pages\ViewTraining;
use App\Filament\Resources\Trainings\RelationManagers\ParticipantsRelationManager;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use App\Services\TrainingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TrainingTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private Employee $head;

    private Employee $operator;

    private Employee $otherDepartment;

    private TrainingService $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 09:00:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(TrainingService::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);

        $production = Department::factory()->create(['name' => 'Produksi']);
        $this->head = $this->employee(PositionLevel::Kepala, $production);
        $this->operator = $this->employee(PositionLevel::Staff, $production, $this->head);
        $this->otherDepartment = $this->employee(PositionLevel::Staff, Department::factory()->create(['name' => 'Gudang']));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_hrd_plans_a_training_adds_a_department_and_participants_are_notified_and_reminded(): void
    {
        Notification::fake();
        $training = $this->planned();

        $added = $this->service->addParticipants($training, [$this->operator->id, $this->head->id, $this->operator->id], $this->hrd);

        $this->assertSame(2, $added);
        $this->assertSame(0, $this->service->addParticipants($training, [$this->operator->id], $this->hrd));
        Notification::assertSentTo($this->operator->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'terdaftar'));

        Setting::put('training.reminder_days', 2);
        $this->assertSame(0, $this->service->sendReminders(), 'Pelatihan 7 hari lagi belum diingatkan.');

        CarbonImmutable::setTestNow('2026-11-09 07:15:00');
        $this->artisan('pelatihan:ingatkan')->assertSuccessful();
        Notification::assertSentTo($this->operator->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_starts_with($notice->title, 'Pengingat pelatihan'));
        $this->assertNotNull($training->fresh()->reminded_at);
        $this->assertSame(0, $this->service->sendReminders(), 'Tidak diingatkan dua kali.');
    }

    public function test_results_are_recorded_and_the_certificate_becomes_an_employee_document_with_expiry(): void
    {
        Storage::fake('local');
        $training = $this->planned(['starts_on' => '2026-11-04', 'ends_on' => '2026-11-04', 'hours' => 6, 'certificate_valid_months' => 24]);
        $this->service->addParticipants($training, [$this->operator->id, $this->head->id], $this->hrd);
        [$operator, $head] = [$this->participant($training, $this->operator), $this->participant($training, $this->head)];

        $this->service->complete($training, [
            $operator->id => ['attendance' => 'hadir', 'passed' => '1', 'score' => '85'],
            $head->id => ['attendance' => 'tidak_hadir', 'passed' => '1', 'score' => '90'],
        ], $this->hrd);

        $this->assertSame(TrainingStatus::Completed, $training->fresh()->status);
        $this->assertSame('Lulus', $operator->fresh()->resultLabel());
        $this->assertNull($head->fresh()->score, 'Yang tidak hadir tidak punya nilai.');
        $this->assertSame(6.0, TrainingService::hoursInYear($this->operator, 2026));
        $this->assertSame(0.0, TrainingService::hoursInYear($this->head, 2026));

        $issued = CarbonImmutable::parse('2026-11-04');
        $this->assertSame('2028-11-04', TrainingService::defaultExpiry($training, $issued)->toDateString());
        Storage::disk('local')->put('dokumen-karyawan/a.pdf', 'pdf');
        $document = $this->service->attachCertificate($operator->fresh(), 'dokumen-karyawan/a.pdf', 'sertifikat.pdf', 'K3-01', $issued, TrainingService::defaultExpiry($training, $issued), $this->hrd);

        $this->assertSame(DocumentType::Certificate, $document->type);
        $this->assertSame($this->operator->id, $document->employee_id);
        $this->assertSame('2028-11-04', $document->expires_on->toDateString());

        Storage::disk('local')->put('dokumen-karyawan/b.pdf', 'pdf');
        $this->service->attachCertificate($operator->fresh(), 'dokumen-karyawan/b.pdf', 'baru.pdf', 'K3-02', $issued, null, $this->hrd);
        $this->assertSame(1, EmployeeDocument::query()->where('employee_id', $this->operator->id)->count(), 'Sertifikat lama diganti, bukan menumpuk.');
        Storage::disk('local')->assertMissing('dokumen-karyawan/a.pdf');

        $this->assertRefused(fn () => $this->service->attachCertificate($head->fresh(), 'x.pdf', 'x.pdf', null, $issued, null, $this->hrd));
    }

    public function test_rules_future_training_cannot_be_completed_cancelled_one_notifies_and_only_hrd_manages(): void
    {
        Notification::fake();
        $training = $this->planned();
        $this->service->addParticipants($training, [$this->operator->id], $this->hrd);

        $this->assertRefused(fn () => $this->service->complete($training, [], $this->hrd));
        $this->assertRefused(fn () => $this->service->addParticipants($training, [$this->head->id], $this->head->user));
        $this->assertRefused(fn () => $this->service->create(['title' => 'X', 'type' => 'internal', 'starts_on' => '2026-11-10', 'ends_on' => '2026-11-09', 'hours' => 1], $this->hrd));
        $this->assertRefused(fn () => $this->service->cancel($training, '', $this->hrd));

        $this->service->cancel($training, 'Pengajar berhalangan', $this->hrd);

        $this->assertSame(TrainingStatus::Cancelled, $training->fresh()->status);
        Notification::assertSentTo($this->operator->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, 'dibatalkan'));
        $this->assertRefused(fn () => $this->service->addParticipants($training->fresh(), [$this->head->id], $this->hrd));
    }

    public function test_supervisor_sees_only_trainings_of_the_team_and_employees_have_no_menu(): void
    {
        $teamTraining = $this->planned(['title' => 'Pelatihan tim produksi']);
        $this->service->addParticipants($teamTraining, [$this->operator->id], $this->hrd);
        $otherTraining = $this->planned(['title' => 'Pelatihan gudang']);
        $this->service->addParticipants($otherTraining, [$this->otherDepartment->id], $this->hrd);

        $this->actingAs($this->head->user);
        Livewire::test(ListTrainings::class)
            ->assertCanSeeTableRecords([$teamTraining])
            ->assertCanNotSeeTableRecords([$otherTraining])
            ->assertActionHidden('create');
        $this->get(route('filament.admin.resources.pelatihan.view', $otherTraining))->assertNotFound();

        $this->actingAs($this->operator->user);
        $this->get(route('filament.admin.resources.pelatihan.index'))->assertForbidden();
    }

    public function test_hrd_runs_the_whole_flow_on_the_web(): void
    {
        Storage::fake('local');
        $this->actingAs($this->hrd);

        Livewire::test(ListTrainings::class)
            ->callAction('create', [
                'title' => 'Operator Forklift',
                'type' => TrainingType::External->value,
                'starts_on' => '2026-11-04',
                'ends_on' => '2026-11-04',
                'hours' => 8,
                'certificate_valid_months' => 60,
            ])
            ->assertHasNoActionErrors();
        $training = Training::query()->sole();

        Livewire::test(ParticipantsRelationManager::class, ['ownerRecord' => $training, 'pageClass' => ViewTraining::class])
            ->callTableAction('add', data: ['department_ids' => [$this->operator->department_id]])
            ->assertHasNoTableActionErrors();
        $this->assertSame(2, $training->participants()->count());

        Livewire::test(ViewTraining::class, ['record' => $training->id])
            ->callAction('complete')
            ->assertHasNoActionErrors();
        $this->assertSame(TrainingStatus::Completed, $training->fresh()->status);
        $this->assertSame(2, $training->participants()->where('attendance', TrainingAttendance::Attended)->count());

        Livewire::test(ParticipantsRelationManager::class, ['ownerRecord' => $training->fresh(), 'pageClass' => ViewTraining::class])
            ->callTableAction('certificate', $this->participant($training, $this->operator), data: [
                'path' => UploadedFile::fake()->create('sertifikat.pdf', 100, 'application/pdf'),
                'number' => 'SIO-1',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame('2031-11-04', $this->participant($training, $this->operator)->certificate->expires_on->toDateString());
    }

    public function test_employee_sees_own_trainings_on_the_phone_and_the_feature_switch_hides_them(): void
    {
        $training = $this->planned(['starts_on' => '2026-11-04', 'ends_on' => '2026-11-04', 'hours' => 3.5]);
        $this->service->addParticipants($training, [$this->operator->id], $this->hrd);
        $this->service->complete($training, [$this->participant($training, $this->operator)->id => ['attendance' => 'hadir', 'score' => 70]], $this->hrd);
        $upcoming = $this->planned(['title' => 'Pelatihan lanjutan']);
        $this->service->addParticipants($upcoming, [$this->operator->id], $this->hrd);

        $this->operator->user->device()->create(['device_id' => 'hp-op']);
        $this->actingAs($this->operator->user, 'sanctum')->withHeader('X-Device-Id', 'hp-op')
            ->getJson('/api/v1/my/trainings')
            ->assertOk()
            ->assertJsonPath('hours_this_year', 3.5)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Pelatihan lanjutan')
            ->assertJsonPath('data.0.is_upcoming', true)
            ->assertJsonPath('data.1.result_label', 'Hadir')
            ->assertJsonPath('data.1.score', 70);

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['training'])));
        $this->getJson('/api/v1/my/trainings')->assertForbidden();
        $this->assertFalse(MenuAccess::allows($this->hrd, 'training'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function planned(array $attributes = []): Training
    {
        return $this->service->create([
            'title' => 'K3 Dasar',
            'type' => TrainingType::Internal->value,
            'starts_on' => '2026-11-11',
            'ends_on' => '2026-11-11',
            'hours' => 4,
            ...$attributes,
        ], $this->hrd);
    }

    private function participant(Training $training, Employee $employee): TrainingParticipant
    {
        return $training->participants()->where('employee_id', $employee->id)->sole();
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

    private function employee(PositionLevel $level, Department $department, ?Employee $supervisor = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
