<?php

namespace Tests\Feature;

use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Filament\Pages\GeneralSettings;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Services\GpsAttendanceService;
use App\Services\StationeryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
    }

    public function test_page_shows_the_default_values_when_nothing_was_changed(): void
    {
        $this->actingAs($this->hrd());

        Livewire::test(GeneralSettings::class)
            ->assertFormSet([
                'attendance_gps_max_accuracy_m' => 100,
                'visit_max_accuracy_m' => 100,
                'visit_max_photo_age_minutes' => 5,
                'security_max_accuracy_m' => 200,
                'security_duplicate_scan_minutes' => 30,
                'stationery_service_weekday' => 3,
            ]);
    }

    public function test_it_team_changes_limits_and_the_phone_app_follows_immediately(): void
    {
        $salesman = Employee::factory()->create(['user_id' => User::factory(), 'department_id' => Department::factory()->create(['name' => 'Sales Retail'])->id]);
        $salesman->user->device()->create(['device_id' => 'hp-sales']);

        $this->actingAs($salesman->user, 'sanctum')->withHeader('X-Device-Id', 'hp-sales')
            ->post(route('api.v1.visits.store'), $this->visit(['accuracy_m' => 150]), ['Accept' => 'application/json'])
            ->assertUnprocessable();

        $this->actingAs($this->itTeam());

        Livewire::test(GeneralSettings::class)
            ->fillForm([
                'attendance_gps_max_accuracy_m' => 300,
                'visit_max_accuracy_m' => 200,
                'visit_max_photo_age_minutes' => 15,
                'security_max_accuracy_m' => 250,
                'security_duplicate_scan_minutes' => 45,
                'stationery_service_weekday' => 5,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Pengaturan disimpan dan langsung berlaku.');

        $this->assertSame(300, GpsAttendanceService::maxAccuracyMeters());
        $this->assertSame(250, Setting::get('security.max_accuracy_m'));
        $this->assertSame(45, Setting::get('security.duplicate_scan_minutes'));
        $this->assertSame('2026-11-06', app(StationeryService::class)->nextServiceDate(CarbonImmutable::parse('2026-11-04'))->toDateString(), 'Hari layanan pindah ke Jumat.');

        $this->actingAs($salesman->user, 'sanctum')->withHeader('X-Device-Id', 'hp-sales')
            ->getJson(route('api.v1.visits.options'))
            ->assertOk()
            ->assertJsonPath('max_accuracy_m', 200)
            ->assertJsonPath('max_photo_age_minutes', 15);

        $this->post(route('api.v1.visits.store'), $this->visit(['accuracy_m' => 150, 'captured_at' => now()->subMinutes(10)->toIso8601String()]), ['Accept' => 'application/json'])
            ->assertCreated();
    }

    public function test_unreasonable_values_are_refused(): void
    {
        $this->actingAs($this->itTeam());

        Livewire::test(GeneralSettings::class)
            ->fillForm(['attendance_gps_max_accuracy_m' => 0, 'visit_max_photo_age_minutes' => 999, 'stationery_service_weekday' => null])
            ->call('save')
            ->assertHasFormErrors(['attendance_gps_max_accuracy_m', 'visit_max_photo_age_minutes', 'stationery_service_weekday']);

        $this->assertSame(100, GpsAttendanceService::maxAccuracyMeters(), 'Nilai lama tetap dipakai.');
    }

    public function test_only_hrd_and_it_can_open_the_page(): void
    {
        $employee = User::factory()->create();
        $employee->assignRole(User::ROLE_EMPLOYEE);

        $this->actingAs($employee)->get(GeneralSettings::getUrl())->assertForbidden();
        $this->actingAs($this->hrd())->get(GeneralSettings::getUrl())->assertOk()->assertSee('Hari layanan ATK');
    }

    public function test_hrd_only_sees_the_settings_and_cannot_change_them(): void
    {
        $this->actingAs($this->hrd());

        Livewire::test(GeneralSettings::class)
            ->assertFormFieldDisabled('attendance_gps_max_accuracy_m')
            ->assertSee('Hanya bisa dilihat')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(100, GpsAttendanceService::maxAccuracyMeters());
    }

    private function itTeam(): User
    {
        $user = User::factory()->create();
        $user->assignRole(User::ROLE_SUPER_ADMIN);

        return $user;
    }

    private function hrd(): User
    {
        $user = User::factory()->create();
        $user->assignRole(User::ROLE_HRD);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function visit(array $override = []): array
    {
        return [
            'category' => VisitCategory::SalesRetail->value,
            'activities' => [VisitActivity::Collection->value],
            'customer_name' => 'Toko Maju Jaya',
            'address' => 'Jl. Daan Mogot 12, Tangerang',
            'outcome' => 'order',
            'notes' => 'Tagihan dibayar sebagian.',
            'latitude' => -6.1781,
            'longitude' => 106.6297,
            'accuracy_m' => 12,
            'is_mock' => '0',
            'captured_at' => now()->subMinute()->toIso8601String(),
            'photo' => UploadedFile::fake()->image('kunjungan.jpg'),
            ...$override,
        ];
    }
}
