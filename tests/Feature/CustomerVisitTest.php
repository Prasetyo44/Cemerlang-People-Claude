<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Filament\Resources\CustomerVisits\CustomerVisitResource;
use App\Filament\Resources\CustomerVisits\Pages\ListCustomerVisits;
use App\Filament\Resources\CustomerVisits\Tables\CustomerVisitsTable;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerVisitTest extends TestCase
{
    use RefreshDatabase;

    private Employee $head;

    private Employee $salesman;

    private Employee $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $retail = Department::factory()->create(['name' => 'Sales Retail']);
        $this->head = $this->employee(PositionLevel::Kepala, $retail);
        $this->salesman = $this->employee(PositionLevel::Staff, $retail, $this->head);
        $this->outsider = $this->employee(PositionLevel::Staff, Department::factory()->create(['name' => 'Gudang']));
    }

    public function test_app_gets_form_options_with_a_suggested_category(): void
    {
        $this->asPhone($this->salesman)->getJson(route('api.v1.visits.options'))
            ->assertOk()
            ->assertJsonPath('default_category', VisitCategory::SalesRetail->value)
            ->assertJsonCount(6, 'activities')
            ->assertJsonCount(7, 'outcomes');
    }

    public function test_retail_visit_with_photo_and_gps_is_recorded(): void
    {
        $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload(['captured_at' => '2026-11-04T02:59:00.000Z']), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.captured_at', '2026-11-04T09:59:00+07:00')
            ->assertJsonPath('data.category_label', 'Sales Retail')
            ->assertJsonPath('data.activities_label', 'Penagihan, Tukar faktur')
            ->assertJsonPath('data.outcome_label', 'Order');

        $visit = CustomerVisit::sole();
        $this->assertSame($this->salesman->id, $visit->employee_id);
        $this->assertSame('hp-'.$this->salesman->id, $visit->device_id);
        Storage::disk('local')->assertExists($visit->photo->path);

        $this->asPhone($this->salesman)->getJson(route('api.v1.visits.index'))->assertOk()->assertJsonCount(1, 'data');
        $this->asPhone($this->head)->getJson(route('api.v1.visits.index'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_fake_gps_weak_signal_and_old_photos_are_rejected(): void
    {
        foreach ([
            [['is_mock' => '1'], 'fake GPS'],
            [['accuracy_m' => 150], 'belum akurat'],
            [['captured_at' => now()->subMinutes(6)->toIso8601String()], 'lebih dari 5 menit'],
            [['captured_at' => now()->addMinutes(5)->toIso8601String()], 'jam HP tidak sesuai'],
        ] as [$override, $message]) {
            $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload($override), ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonPath('message', fn (string $text): bool => str_contains($text, $message));
        }

        $this->assertSame(0, CustomerVisit::count());
    }

    public function test_retail_activities_are_required_for_retail_and_refused_for_others(): void
    {
        $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload(['activities' => []]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', 'Pilih minimal satu kegiatan Sales Retail.');

        $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload(['category' => VisitCategory::PaintTechnician->value]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $text): bool => str_contains($text, 'tidak berlaku'));

        $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload(['category' => VisitCategory::PaintTechnician->value, 'activities' => []]), ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_photo_must_be_a_camera_jpg(): void
    {
        $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload(['photo' => UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf')]), ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
    }

    public function test_supervisor_sees_team_visits_and_photo_but_others_do_not(): void
    {
        $this->asPhone($this->salesman)->post(route('api.v1.visits.store'), $this->payload(), ['Accept' => 'application/json'])->assertCreated();
        $visit = CustomerVisit::sole();

        $this->actingAs($this->head->user, 'web');
        $this->get(CustomerVisitResource::getUrl('index'))->assertOk();
        $this->get(CustomerVisitResource::getUrl('view', ['record' => $visit]))->assertOk()->assertSee('Toko Maju Jaya');
        $this->get(route('attachments.show', $visit->photo))->assertOk();

        $this->actingAs($this->outsider->user, 'web');
        $this->get(CustomerVisitResource::getUrl('view', ['record' => $visit]))->assertNotFound();
        $this->get(route('attachments.show', $visit->photo))->assertForbidden();
    }

    public function test_report_filters_by_period_and_activity_and_downloads_csv(): void
    {
        $hrd = $this->employee(PositionLevel::Staff, Department::factory()->create(['name' => 'HRD']))->user;
        $hrd->assignRole(User::ROLE_HRD);
        $thisMonth = CustomerVisit::factory()->for($this->salesman)->create([
            'category' => VisitCategory::SalesRetail, 'activities' => [VisitActivity::Collection], 'customer_name' => 'Toko Bulan Ini',
        ]);
        $lastMonth = CustomerVisit::factory()->for($this->outsider)->create(['created_at' => now()->subMonth(), 'customer_name' => 'Toko Bulan Lalu']);
        $otherActivity = CustomerVisit::factory()->for($this->salesman)->create([
            'category' => VisitCategory::SalesRetail, 'activities' => [VisitActivity::Order],
        ]);

        $this->actingAs($hrd);

        Livewire::test(ListCustomerVisits::class)
            ->assertCanSeeTableRecords([$thisMonth, $otherActivity])
            ->assertCanNotSeeTableRecords([$lastMonth])
            ->filterTable('activity', ['activity' => VisitActivity::Collection->value])
            ->assertCanSeeTableRecords([$thisMonth])
            ->assertCanNotSeeTableRecords([$otherActivity])
            ->callAction('download')
            ->assertFileDownloaded();
    }

    public function test_weekly_period_runs_monday_to_sunday(): void
    {
        [$start, $end] = CustomerVisitsTable::periodRange(CustomerVisitsTable::PERIOD_WEEK, '2026-11-04');

        $this->assertSame('2026-11-02 00:00:00', $start->toDateTimeString());
        $this->assertSame('2026-11-08 23:59:59', $end->toDateTimeString());
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [
            'category' => VisitCategory::SalesRetail->value,
            'activities' => [VisitActivity::Collection->value, VisitActivity::InvoiceExchange->value],
            'customer_name' => 'Toko Maju Jaya',
            'address' => 'Jl. Daan Mogot 12, Tangerang',
            'store_code' => 'TGR-001',
            'reference_no' => 'INV/2026/11/0042',
            'outcome' => 'order',
            'notes' => 'Tagihan dibayar sebagian, faktur ditukar.',
            'latitude' => -6.1781,
            'longitude' => 106.6297,
            'accuracy_m' => 12,
            'is_mock' => '0',
            'captured_at' => now()->subMinute()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('kunjungan.jpg'),
            ...$override,
        ];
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

    private function asPhone(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-'.$employee->id]);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-'.$employee->id);
    }
}
