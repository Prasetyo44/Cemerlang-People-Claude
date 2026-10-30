<?php

namespace Tests\Feature;

use App\Enums\KpiDirection;
use App\Enums\KpiPeriodType;
use App\Enums\PerformanceReviewStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\KpiTemplates\Pages\CreateKpiTemplate;
use App\Filament\Resources\PerformanceReviews\Pages\ListPerformanceReviews;
use App\Filament\Resources\PerformanceReviews\Pages\ViewPerformanceReview;
use App\Filament\Resources\PerformanceReviews\PerformanceReviewResource;
use App\Models\Department;
use App\Models\Employee;
use App\Models\KpiTemplate;
use App\Models\PerformanceReview;
use App\Models\Position;
use App\Models\User;
use App\Notifications\PerformanceReviewPublished;
use App\Services\KpiPresets;
use App\Services\PerformanceReviewService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PerformanceReviewTest extends TestCase
{
    use RefreshDatabase;

    private PerformanceReviewService $service;

    private Department $qc;

    private Employee $manager;

    private Employee $head;

    private Employee $staff;

    private User $hrd;

    private KpiTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(RoleSeeder::class);
        $this->service = app(PerformanceReviewService::class);

        $this->qc = Department::factory()->create(['name' => 'QC Tinta']);
        $this->manager = $this->employee(PositionLevel::Manager, null);
        $this->head = $this->employee(PositionLevel::Kepala, $this->manager);
        $this->staff = $this->employee(PositionLevel::Staff, $this->head);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);

        $this->template = KpiTemplate::query()->create(['name' => 'KPI QC', 'department_id' => $this->qc->id, 'period_type' => KpiPeriodType::Quarterly]);
        $this->template->metrics()->createMany([
            ['name' => 'Pengujian sesuai SLA', 'weight' => 50, 'target' => 95, 'unit' => '%', 'direction' => KpiDirection::Higher, 'evidence_source' => 'Log sampel'],
            ['name' => 'Rework', 'weight' => 30, 'target' => 2, 'unit' => '%', 'direction' => KpiDirection::Lower, 'evidence_source' => 'Rekap rework'],
            ['name' => 'Kepatuhan SOP', 'weight' => 20, 'target' => 4, 'unit' => 'skala', 'direction' => KpiDirection::Rating, 'evidence_source' => 'Checklist'],
        ]);
    }

    public function test_supervisor_scores_and_publishes_a_review(): void
    {
        $review = $this->service->create($this->staff, $this->template, 2026, 3, $this->head->user);

        $this->assertSame('Triwulan 3 2026', $review->periodLabel());
        $this->assertCount(3, $review->lines);
        $this->assertFalse($this->staff->user->can('view', $review), 'Draf belum terlihat oleh karyawan.');

        [$sla, $rework, $sop] = $review->lines->all();
        $this->service->saveActuals($review, $this->head->user, [$sla->id => ['actual' => 114], $rework->id => ['actual' => 1]], null, null);
        $this->assertNull($review->refresh()->score, 'Belum lengkap, belum ada skor total.');

        try {
            $this->service->publish($review, $this->head->user);
            $this->fail('Belum lengkap.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('semua indikator', $exception->getMessage());
        }

        $this->service->saveActuals($review, $this->head->user, [
            $sla->id => ['actual' => 114, 'evidence_note' => 'Log Q3'], $rework->id => ['actual' => 1], $sop->id => ['actual' => 3],
        ], 'Teliti', 'Perlu lebih cepat');

        $review->refresh();
        $this->assertSame(120.0, $review->lines[0]->score, 'Skor dibatasi 120.');
        $this->assertSame(120.0, $review->lines[1]->score, 'Rework 1% dari target 2% = 200%, dibatasi 120.');
        $this->assertSame(75.0, $review->lines[2]->score, 'Skala 3 = 75.');
        $this->assertSame(111.0, $review->score, '120×0,5 + 120×0,3 + 75×0,2');
        $this->assertSame('A', $review->grade);

        $this->service->publish($review, $this->head->user);

        $this->assertSame(PerformanceReviewStatus::Published, $review->refresh()->status);
        $this->assertTrue($this->staff->user->can('view', $review));
        Notification::assertSentTo($this->staff->user, PerformanceReviewPublished::class);
        $this->assertFalse($this->service->canEdit($review, $this->head->user), 'Terbit tidak bisa diubah.');

        $this->service->reopen($review, $this->hrd);
        $this->assertSame(PerformanceReviewStatus::Draft, $review->refresh()->status);
    }

    public function test_only_supervisors_up_the_chain_or_hrd_can_review_and_never_themselves(): void
    {
        $this->assertTrue(PerformanceReviewService::canReview($this->manager->user, $this->staff), 'Atasan dari atasan boleh.');
        $this->assertTrue(PerformanceReviewService::canReview($this->hrd, $this->staff));
        $this->assertFalse(PerformanceReviewService::canReview($this->staff->user, $this->head), 'Bawahan tidak menilai atasan.');
        $this->assertFalse(PerformanceReviewService::canReview($this->staff->user, $this->staff));

        $outsider = $this->employee(PositionLevel::Manager, null);
        $this->assertFalse(PerformanceReviewService::canReview($outsider->user, $this->staff));

        $this->service->create($this->staff, $this->template, 2026, 3, $this->head->user);

        $this->expectExceptionMessage('sudah ada');
        $this->service->create($this->staff, $this->template, 2026, 3, $this->manager->user);
    }

    public function test_template_must_fit_the_department_and_rating_input_is_validated(): void
    {
        $sales = $this->employee(PositionLevel::Staff, $this->head, Department::factory()->create());

        try {
            $this->service->create($sales, $this->template, 2026, 3, $this->head->user);
            $this->fail('Rancangan QC tidak berlaku untuk departemen lain.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('tidak berlaku', $exception->getMessage());
        }

        $review = $this->service->create($this->staff, $this->template, 2026, 4, $this->head->user);

        $this->expectExceptionMessage('angka bulat 1–5');
        $this->service->saveActuals($review, $this->head->user, [$review->lines[2]->id => ['actual' => 3.5]], null, null);
    }

    public function test_presets_and_template_form_require_weights_to_total_100(): void
    {
        foreach (['Sales Retail', 'QC Tinta', 'HRD', 'Maintenance', 'Gudang', 'Lainnya'] as $department) {
            $this->assertNull(PerformanceReviewService::validateMetrics(KpiPresets::forDepartment($department)), $department);
        }

        $this->actingAs($this->hrd);
        $metric = ['name' => 'Target kerja', 'direction' => 'higher', 'weight' => 60, 'target' => 100, 'unit' => '%', 'evidence_source' => 'Laporan'];

        Livewire::test(CreateKpiTemplate::class)
            ->fillForm(['name' => 'KPI umum', 'period_type' => 'triwulanan', 'metrics' => [$metric]])
            ->call('create')
            ->assertHasFormErrors(['metrics']);

        Livewire::test(CreateKpiTemplate::class)
            ->fillForm(['name' => 'KPI umum', 'period_type' => 'triwulanan', 'metrics' => [$metric, [...$metric, 'name' => 'Mutu', 'weight' => 40]]])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame([60.0, 40.0], KpiTemplate::query()->where('name', 'KPI umum')->sole()->metrics->pluck('weight')->all());
    }

    public function test_web_pages_create_fill_and_publish(): void
    {
        $this->actingAs($this->head->user);

        Livewire::test(ListPerformanceReviews::class)
            ->callAction('create', data: ['employee_id' => $this->staff->id, 'kpi_template_id' => $this->template->id, 'period_year' => 2026, 'period_number' => 2])
            ->assertHasNoActionErrors();

        $review = PerformanceReview::query()->sole();
        $actuals = $review->lines->mapWithKeys(fn ($line): array => [$line->id => ['actual' => 4, 'evidence_note' => null]])->all();

        Livewire::test(ViewPerformanceReview::class, ['record' => $review->getRouteKey()])
            ->callAction('fill', data: ['actuals' => $actuals, 'strengths' => 'Rapi', 'improvements' => 'Kecepatan'])
            ->assertHasNoActionErrors()
            ->callAction('publish');

        $this->assertSame(PerformanceReviewStatus::Published, $review->refresh()->status);

        $this->actingAs($this->staff->user);
        $this->assertSame([$review->id], PerformanceReviewResource::getEloquentQuery()->pluck('id')->all());
    }

    private function employee(PositionLevel $level, ?Employee $supervisor, ?Department $department = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => ($department ?? $this->qc)->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
