<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Candidates\Pages\ListCandidates;
use App\Filament\Resources\Candidates\Pages\ViewCandidate;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\RecruitmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private RecruitmentService $service;

    private User $hrd;

    private Department $qc;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->service = app(RecruitmentService::class);
        $this->qc = Department::factory()->create(['name' => 'QC Tinta']);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
    }

    public function test_hrd_registers_a_candidate_and_moves_through_the_stages(): void
    {
        $candidate = $this->service->register($this->candidateData(), [UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf')], $this->hrd);

        $this->assertSame(CandidateStage::Applied, $candidate->stage);
        $this->assertCount(1, $candidate->attachments);

        try {
            $this->service->move($candidate, $this->hrd, ['stage' => 'interview']);
            $this->fail('Interview butuh jadwal.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('jadwal', $exception->getMessage());
        }

        $this->service->move($candidate, $this->hrd, ['stage' => 'interview', 'interview_at' => '2026-11-03 10:00:00', 'interviewer' => 'Rina']);
        $this->assertSame('Rina', $candidate->refresh()->interviewer);

        try {
            $this->service->move($candidate, $this->hrd, ['stage' => 'diterima']);
            $this->fail('Diterima butuh tanggal mulai.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('mulai bekerja', $exception->getMessage());
        }

        $this->service->move($candidate, $this->hrd, ['stage' => 'diterima', 'planned_join_date' => '2026-11-10']);
        $this->assertSame(CandidateStage::Hired, $candidate->refresh()->stage);
        $this->assertSame(['Pindah ke Diterima', 'Pindah ke Interview', 'Lamaran dicatat'], $candidate->events->pluck('action')->all());

        $this->expectExceptionMessage('tidak bisa dipindah');
        $this->service->move($candidate, $this->hrd, ['stage' => 'ditolak', 'rejection_reason' => 'Batal']);
    }

    public function test_rejection_needs_a_reason_and_only_hrd_manages_candidates(): void
    {
        $candidate = $this->service->register($this->candidateData(), [], $this->hrd);

        try {
            $this->service->move($candidate, $this->hrd, ['stage' => 'ditolak']);
            $this->fail('Butuh alasan.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('alasan', $exception->getMessage());
        }

        $manager = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => $this->qc->id, 'position_id' => Position::factory()->level(PositionLevel::Manager)]);
        $this->assertFalse($manager->user->can('view', $candidate), 'Data pelamar hanya untuk HRD.');
        $this->assertFalse($this->service->canMove($candidate, $manager->user));

        $this->expectExceptionMessage('hanya dikelola HRD');
        $this->service->register($this->candidateData(), [], $manager->user);
    }

    public function test_application_date_cannot_be_in_the_future(): void
    {
        $this->expectExceptionMessage('masa depan');
        $this->service->register([...$this->candidateData(), 'applied_on' => today()->addDay()->toDateString()], [], $this->hrd);
    }

    public function test_web_pages_register_move_and_create_the_employee(): void
    {
        $this->actingAs($this->hrd);

        Livewire::test(ListCandidates::class)
            ->callAction('create', data: [...$this->candidateData(), 'files' => [UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')]])
            ->assertHasNoActionErrors();

        $candidate = Candidate::query()->sole();
        $this->assertCount(1, $candidate->attachments);

        Livewire::test(ViewCandidate::class, ['record' => $candidate->getRouteKey()])
            ->callAction('move', data: ['stage' => 'diterima', 'planned_join_date' => '2026-11-10'])
            ->assertHasNoActionErrors()
            ->assertActionVisible('createEmployee');

        Livewire::withQueryParams(['kandidat' => $candidate->id])
            ->test(CreateEmployee::class)
            ->assertSchemaStateSet(['name' => 'Lestari Putri', 'email' => 'lestari@contoh.test', 'department_id' => $this->qc->id, 'join_date' => '2026-11-10'])
            ->fillForm([
                'nik' => 'K0099', 'branch_id' => Branch::factory()->create()->id, 'position_id' => Position::factory()->create()->id,
                'employment_type' => 'kontrak', 'contract_end_date' => '2027-11-09', 'attendance_mode' => 'mesin',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->where('nik', 'K0099')->sole();
        $this->assertSame('Lestari Putri', $employee->name);
        $this->assertSame($employee->id, $candidate->refresh()->employee_id);
        $this->assertSame('Data karyawan dibuat', $candidate->events->first()->action);

        Livewire::test(ViewCandidate::class, ['record' => $candidate->getRouteKey()])
            ->assertActionHidden('createEmployee');
    }

    /**
     * @return array<string, mixed>
     */
    private function candidateData(): array
    {
        return [
            'name' => 'Lestari Putri', 'email' => 'lestari@contoh.test', 'phone' => '081234567890', 'position_applied' => 'Staf QC Tinta',
            'department_id' => $this->qc->id, 'source' => 'JobStreet', 'applied_on' => today()->subDays(2)->toDateString(),
        ];
    }
}
