<?php

namespace Tests\Feature\Api;

use App\Enums\DocumentType;
use App\Enums\KpiDirection;
use App\Enums\KpiPeriodType;
use App\Enums\PerformanceReviewStatus;
use App\Enums\PositionLevel;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\HrLetter;
use App\Models\KpiTemplate;
use App\Models\Position;
use App\Models\User;
use App\Services\PerformanceReviewService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Dokumen, surat HR, dan penilaian kinerja dari aplikasi Android.
 */
class MyRecordsApiTest extends TestCase
{
    use RefreshDatabase;

    private Department $qc;

    private Employee $head;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $this->qc = Department::factory()->create(['name' => 'QC']);
        $this->head = $this->employee(PositionLevel::Kepala, null);
        $this->staff = $this->employee(PositionLevel::Staff, $this->head);
    }

    public function test_employee_sees_and_opens_only_their_own_documents_and_letters(): void
    {
        Storage::disk('local')->put('dokumen-karyawan/ktp.jpg', 'gambar');
        $own = EmployeeDocument::factory()->create(['employee_id' => $this->staff->id, 'type' => DocumentType::Contract, 'path' => 'dokumen-karyawan/ktp.jpg', 'original_name' => 'kontrak.jpg', 'expires_on' => today()->addDays(10)]);
        $other = EmployeeDocument::factory()->create(['employee_id' => $this->head->id]);
        HrLetter::factory()->create(['employee_id' => $this->staff->id, 'subject' => 'Pengajuan KPR']);
        HrLetter::factory()->create(['employee_id' => $this->head->id, 'subject' => 'Bukan milik staf']);

        $this->asEmployee($this->staff)->getJson(route('api.v1.my.documents'))
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type_label', 'Kontrak kerja')
            ->assertJsonPath('data.0.is_image', true)
            ->assertJsonPath('data.0.expires_soon', true);
        $this->asEmployee($this->staff)->get(route('api.v1.my.documents.file', $own))->assertOk();
        $this->asEmployee($this->staff)->getJson(route('api.v1.my.documents.file', $other))->assertForbidden();

        $this->asEmployee($this->staff)->getJson(route('api.v1.my.letters'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.subject', 'Pengajuan KPR');
    }

    public function test_supervisor_fills_and_publishes_a_review_and_the_employee_sees_the_result(): void
    {
        $template = KpiTemplate::query()->create(['name' => 'KPI QC', 'department_id' => $this->qc->id, 'period_type' => KpiPeriodType::Quarterly]);
        $template->metrics()->createMany([
            ['name' => 'Pengujian sesuai SLA', 'weight' => 60, 'target' => 95, 'unit' => '%', 'direction' => KpiDirection::Higher, 'evidence_source' => 'Log sampel'],
            ['name' => 'Kepatuhan SOP', 'weight' => 40, 'target' => 4, 'unit' => 'skala', 'direction' => KpiDirection::Rating, 'evidence_source' => 'Checklist'],
        ]);
        $review = app(PerformanceReviewService::class)->create($this->staff, $template, 2026, 3, $this->head->user);
        [$sla, $sop] = $review->lines->all();

        $this->asEmployee($this->staff)->getJson(route('api.v1.reviews.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->asEmployee($this->staff)->getJson(route('api.v1.reviews.show', $review))->assertForbidden();
        $this->asEmployee($this->head)->getJson(route('api.v1.reviews.index', ['filter' => 'menilai']))
            ->assertOk()->assertJsonPath('data.0.id', $review->id)->assertJsonPath('data.0.can_edit', true);

        $this->asEmployee($this->head)->postJson(route('api.v1.reviews.save', $review), [
            'actuals' => [$sla->id => ['actual' => 95], $sop->id => ['actual' => 4]],
            'strengths' => 'Teliti',
            'improvements' => 'Dokumentasi',
            'publish' => true,
        ])->assertOk()->assertJsonPath('data.status', PerformanceReviewStatus::Published->value)->assertJsonPath('data.grade', 'B');

        $this->asEmployee($this->staff)->getJson(route('api.v1.reviews.index'))
            ->assertOk()->assertJsonPath('data.0.period', 'Triwulan 3 2026')->assertJsonPath('data.0.can_edit', false);
        $this->asEmployee($this->head)->postJson(route('api.v1.reviews.save', $review), ['strengths' => 'Ubah'])->assertUnprocessable();
    }

    private function employee(PositionLevel $level, ?Employee $supervisor): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $this->qc->id,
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
