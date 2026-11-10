<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Enums\EmploymentType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Candidates\Pages\ViewCandidate;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\JobVacancies\Pages\ManageJobVacancies;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\JobVacancy;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Services\RecruitmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OnlineRecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private JobVacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->vacancy = JobVacancy::factory()->create([
            'title' => 'Operator Produksi Tinta',
            'department_id' => Department::factory()->create(['name' => 'Produksi'])->id,
            'position_id' => Position::factory()->create()->id,
            'branch_id' => Branch::factory()->create()->id,
        ]);
    }

    public function test_career_page_lists_only_open_vacancies(): void
    {
        JobVacancy::factory()->closed()->create(['title' => 'Lowongan Tertutup']);
        JobVacancy::factory()->create(['title' => 'Lowongan Kedaluwarsa', 'closes_on' => today()->subDay()->toDateString()]);

        $this->get(route('careers.index'))
            ->assertOk()
            ->assertSee('Operator Produksi Tinta')
            ->assertDontSee('Lowongan Tertutup')
            ->assertDontSee('Lowongan Kedaluwarsa');

        $this->get(route('careers.show', $this->vacancy))->assertOk()->assertSee('Kirim lamaran');
        $this->get(route('careers.show', JobVacancy::query()->where('title', 'Lowongan Tertutup')->sole()))->assertNotFound();
    }

    public function test_applicant_applies_without_login_and_hrd_is_notified(): void
    {
        $this->post(route('careers.apply', $this->vacancy), $this->application())
            ->assertRedirect(route('careers.show', $this->vacancy))
            ->assertSessionHas('career_applied');

        $candidate = Candidate::query()->sole();
        $this->assertSame('Sari Wulandari', $candidate->name);
        $this->assertSame(RecruitmentService::WEB_SOURCE, $candidate->source);
        $this->assertSame($this->vacancy->id, $candidate->job_vacancy_id);
        $this->assertSame($this->vacancy->department_id, $candidate->department_id);
        $this->assertSame(CandidateStage::Applied, $candidate->stage);
        $this->assertSame(['CV Sari Wulandari.pdf'], $candidate->attachments->pluck('original_name')->all());
        $this->assertNull($candidate->attachments->first()->uploaded_by_user_id);
        $this->assertSame('Melamar lewat website', $candidate->events->first()->action);
        $this->assertSame('Pelamar (website)', $candidate->events->first()->actor_name);
        $this->assertStringContainsString('Lamaran baru: Sari Wulandari', $this->hrd->notifications()->sole()->data['title']);

        $this->post(route('careers.apply', $this->vacancy), $this->application())
            ->assertSessionHasErrors(['form' => 'Anda sudah melamar lowongan ini dan lamaran masih kami proses. Tidak perlu mengirim ulang.']);
        $this->assertSame(1, Candidate::query()->count());
    }

    public function test_application_needs_cv_consent_and_an_open_vacancy(): void
    {
        $this->post(route('careers.apply', $this->vacancy), [...$this->application(), 'cv' => null, 'consent' => null])
            ->assertSessionHasErrors(['cv', 'consent']);

        $this->post(route('careers.apply', $this->vacancy), [...$this->application(), 'website' => 'spam'])
            ->assertRedirect();
        $this->assertSame(0, Candidate::query()->count(), 'Isian jebakan robot tidak menyimpan lamaran.');

        $this->vacancy->update(['is_open' => false]);
        $this->post(route('careers.apply', $this->vacancy), $this->application())
            ->assertSessionHasErrors(['form' => 'Lowongan ini sudah ditutup. Silakan lihat lowongan lain.']);

        $this->vacancy->update(['is_open' => true]);
        app(RecruitmentService::class)->saveCareerSettings(['is_open' => false], $this->hrd);
        $this->get(route('careers.index'))->assertOk()->assertDontSee('Operator Produksi Tinta');
    }

    public function test_tests_and_interviews_are_scheduled_scored_and_shared_by_whatsapp(): void
    {
        $service = app(RecruitmentService::class);
        $this->post(route('careers.apply', $this->vacancy), $this->application());
        $candidate = Candidate::query()->sole();

        $service->move($candidate, $this->hrd, ['stage' => 'screening']);

        try {
            $service->move($candidate, $this->hrd, ['stage' => 'tes']);
            $this->fail('Tes butuh jadwal.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('jadwal', $exception->getMessage());
        }

        $service->move($candidate, $this->hrd, ['stage' => 'tes', 'title' => 'Psikotes', 'scheduled_at' => '2026-11-12 09:00', 'assessor' => 'Dewi (HRD)']);
        $service->addSchedule($candidate->refresh(), $this->hrd, ['title' => 'Tes praktik warna', 'scheduled_at' => '2026-11-12 13:00', 'assessor' => 'Rina (QC)']);
        $this->assertSame(['Psikotes', 'Tes praktik warna'], $candidate->assessments()->pluck('title')->all());

        $whatsapp = (string) $service->whatsappUrl($candidate->refresh());
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $whatsapp);
        $this->assertStringContainsString('Psikotes', urldecode($whatsapp));

        Setting::put('recruitment.pass_score', 75);
        [$psychotest, $practice] = $candidate->assessments->all();
        $service->recordResult($psychotest, $this->hrd, ['score' => 80]);
        $service->recordResult($practice, $this->hrd, ['score' => 70, 'notes' => 'Kurang teliti']);
        $this->assertSame(['lulus', 'tidak_lulus'], $candidate->assessments()->pluck('result')->all());

        $this->expectExceptionMessage('antara 0 dan 100');
        $service->recordResult($practice, $this->hrd, ['score' => 150]);
    }

    public function test_hrd_runs_the_whole_flow_from_the_panel_and_creates_the_employee(): void
    {
        $this->post(route('careers.apply', $this->vacancy), $this->application());
        $candidate = Candidate::query()->sole();
        $this->actingAs($this->hrd);

        Livewire::test(ViewCandidate::class, ['record' => $candidate->getRouteKey()])
            ->assertActionVisible('whatsapp')
            ->assertActionHidden('recordResult')
            ->callAction('move', data: ['stage' => 'interview', 'title' => 'Wawancara HRD', 'scheduled_at' => '2026-11-13 10:00', 'assessor' => 'Dewi'])
            ->assertHasNoActionErrors()
            ->assertActionVisible('recordResult')
            ->callAction('recordResult', data: ['result' => 'lulus', 'notes' => 'Komunikatif'])
            ->assertHasNoActionErrors()
            ->callAction('move', data: ['stage' => 'offering'])
            ->callAction('move', data: ['stage' => 'diterima', 'planned_join_date' => '2026-11-20'])
            ->assertHasNoActionErrors();

        $candidate->refresh();
        $this->assertSame(CandidateStage::Hired, $candidate->stage);
        $this->assertSame('Dewi', $candidate->interviewer);
        $this->assertSame('lulus', $candidate->assessments()->sole()->result);

        Livewire::withQueryParams(['kandidat' => $candidate->id])
            ->test(CreateEmployee::class)
            ->assertSchemaStateSet([
                'name' => 'Sari Wulandari', 'birth_date' => '2000-05-17', 'join_date' => '2026-11-20',
                'department_id' => $this->vacancy->department_id, 'position_id' => $this->vacancy->position_id,
                'branch_id' => $this->vacancy->branch_id, 'employment_type' => EmploymentType::Contract,
            ]);
    }

    public function test_hrd_manages_vacancies_and_the_career_page_and_others_cannot(): void
    {
        $this->actingAs($this->hrd);

        Livewire::test(ManageJobVacancies::class)
            ->callAction('create', data: ['title' => 'Staf Gudang', 'quota' => 2, 'is_open' => true])
            ->assertHasNoActionErrors()
            ->callAction('careerSettings', data: ['is_open' => true, 'title' => 'Lowongan Kerja', 'intro' => 'Ayo bergabung', 'success_message' => ''])
            ->assertHasNoActionErrors();

        $this->assertSame($this->hrd->id, JobVacancy::query()->where('title', 'Staf Gudang')->sole()->created_by_user_id);
        $this->get(route('careers.index'))->assertSee('Lowongan Kerja')->assertSee('Ayo bergabung')->assertSee('Staf Gudang');

        $finance = User::factory()->create();
        $finance->assignRole(User::ROLE_FINANCE);
        $this->assertFalse($finance->can('viewAny', JobVacancy::class));
    }

    /**
     * @return array<string, mixed>
     */
    private function application(): array
    {
        return [
            'name' => 'Sari Wulandari', 'email' => 'sari@contoh.test', 'phone' => '0812-3456-7890', 'birth_date' => '2000-05-17',
            'last_education' => 'smk', 'school_major' => 'Kimia Industri', 'address' => 'Jl. Melati No. 5, Tangerang',
            'experience' => 'Operator mesin 2 tahun', 'cv' => UploadedFile::fake()->create('cv saya.pdf', 300, 'application/pdf'), 'consent' => '1',
        ];
    }
}
