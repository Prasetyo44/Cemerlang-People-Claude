<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Enums\VisitOutcome;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\SalesMonitoring;
use App\Models\CustomerVisit;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Services\SalesMonitor;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class SalesMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private Department $industry;

    private Department $retail;

    private Employee $industryHead;

    private Employee $industrySales;

    private Employee $retailSales;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 15:00:00');
        $this->seed(RoleSeeder::class);
        $this->director = User::factory()->create();
        $this->director->assignRole(User::ROLE_DIRECTOR);

        $this->industry = Department::factory()->create(['name' => 'Sales Industri', 'is_sales_team' => true]);
        $this->retail = Department::factory()->create(['name' => 'Sales Retail', 'is_sales_team' => true]);
        Department::factory()->create(['name' => 'Produksi']);

        $this->industryHead = $this->employee($this->industry, PositionLevel::Kepala);
        $this->industrySales = $this->employee($this->industry, PositionLevel::Staff, $this->industryHead);
        $idleSales = $this->employee($this->industry, PositionLevel::Staff, $this->industryHead);
        $retailHead = $this->employee($this->retail, PositionLevel::Kepala);
        $this->retailSales = $this->employee($this->retail, PositionLevel::Staff, $retailHead);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_director_sees_each_team_with_visits_orders_and_who_has_not_visited(): void
    {
        CustomerVisit::factory()->create(['employee_id' => $this->industrySales->id, 'outcome' => VisitOutcome::Ordered, 'captured_at' => '2026-11-04 09:10:00', 'customer_name' => 'PT Kemasan Prima']);
        CustomerVisit::factory()->create(['employee_id' => $this->industrySales->id, 'captured_at' => '2026-11-04 13:45:00', 'customer_name' => 'PT Plastindo']);
        CustomerVisit::factory()->create(['employee_id' => $this->industrySales->id, 'captured_at' => '2026-11-01 10:00:00']);
        CustomerVisit::factory()->create(['employee_id' => $this->retailSales->id, 'captured_at' => '2026-11-04 10:00:00']);

        $monitor = app(SalesMonitor::class);
        $this->assertSame(['Sales Industri', 'Sales Retail'], $monitor->teamsFor($this->director)->pluck('name')->all());

        $summary = $monitor->summary($this->industry, $this->director, CarbonImmutable::today());

        $this->assertSame(['members' => 2, 'visited' => 1, 'visits' => 2, 'orders' => 1, 'overdue' => 0, 'week_visits' => 3], $summary['stats']);
        $this->assertSame([$this->industryHead->name], $summary['leaders']);
        $this->assertSame(0, $summary['rows'][0]['visits'], 'Sales yang belum kunjungan tampil paling atas.');
        $this->assertSame('PT Plastindo', $summary['rows'][1]['last_customer']);
        $this->assertSame('09:10', $summary['rows'][1]['first_at']->format('H:i'));
        $this->assertCount(2, $summary['points']);
    }

    public function test_map_uses_openstreetmap_without_a_google_maps_key(): void
    {
        CustomerVisit::factory()->create(['employee_id' => $this->industrySales->id, 'captured_at' => '2026-11-04 10:00:00']);

        $this->actingAs($this->industryHead->user)->get(SalesMonitoring::getUrl())
            ->assertOk()->assertSee('tile.openstreetmap.org', false)->assertDontSee('maps.googleapis.com', false);
    }

    public function test_map_uses_google_maps_when_a_key_is_set(): void
    {
        CustomerVisit::factory()->create(['employee_id' => $this->industrySales->id, 'captured_at' => '2026-11-04 10:00:00']);
        config(['services.google_maps.key' => 'kunci-uji']);

        $this->actingAs($this->industryHead->user)->get(SalesMonitoring::getUrl())
            ->assertOk()->assertSee('maps.googleapis.com/maps/api/js?key=kunci-uji', false)->assertSee('useGoogle: true', false);
    }

    public function test_it_team_sets_the_google_maps_key_from_the_panel_and_it_stays_out_of_the_audit_log(): void
    {
        CustomerVisit::factory()->create(['employee_id' => $this->industrySales->id, 'captured_at' => '2026-11-04 10:00:00']);
        config(['services.google_maps.key' => 'kunci-dari-env']);
        $it = User::factory()->create();
        $it->assignRole(User::ROLE_SUPER_ADMIN);

        Livewire::actingAs($it)->test(GeneralSettings::class)
            ->set('data.maps_google_api_key', 'AIza bukan kunci')
            ->call('save')
            ->assertHasErrors(['data.maps_google_api_key']);

        Livewire::actingAs($it)->test(GeneralSettings::class)
            ->set('data.maps_google_api_key', ' AIzaSyKunciPanel_12-ab ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('AIzaSyKunciPanel_12-ab', Setting::googleMapsKey(), 'Kunci dari panel didahulukan daripada .env.');
        $this->actingAs($this->industryHead->user)->get(SalesMonitoring::getUrl())
            ->assertOk()->assertSee('maps/api/js?key=AIzaSyKunciPanel_12-ab', false);

        $log = Activity::query()->where('description', 'maps.google_api_key')->sole();
        $this->assertSame('••••2-ab', $log->properties['attributes']['value']);
        $this->assertStringNotContainsString('AIzaSyKunciPanel', $log->properties->toJson());
    }

    public function test_follow_up_is_overdue_until_the_customer_is_visited_again(): void
    {
        CustomerVisit::factory()->create([
            'employee_id' => $this->retailSales->id, 'customer_name' => 'Toko Cat Makmur', 'outcome' => VisitOutcome::NeedsFollowUp,
            'follow_up_on' => '2026-11-02', 'captured_at' => '2026-10-30 10:00:00',
        ]);
        CustomerVisit::factory()->create([
            'employee_id' => $this->retailSales->id, 'customer_name' => 'Toko Baru', 'outcome' => VisitOutcome::RevisitNeeded,
            'follow_up_on' => '2026-11-06', 'captured_at' => '2026-11-03 10:00:00',
        ]);

        $monitor = app(SalesMonitor::class);
        $this->assertSame(['Toko Cat Makmur'], $monitor->overdueFollowUps([$this->retailSales->id], CarbonImmutable::today())->pluck('customer_name')->all());

        CustomerVisit::factory()->create(['employee_id' => $this->retailSales->id, 'customer_name' => 'Toko Cat Makmur', 'captured_at' => '2026-11-04 11:00:00']);

        $this->assertTrue($monitor->overdueFollowUps([$this->retailSales->id], CarbonImmutable::today())->isEmpty());
    }

    public function test_team_head_sees_only_own_team_and_sales_staff_cannot_open_the_page(): void
    {
        $this->assertSame(['Sales Industri'], app(SalesMonitor::class)->teamsFor($this->industryHead->user)->pluck('name')->all());

        $this->actingAs($this->industryHead->user)->get(SalesMonitoring::getUrl())->assertOk()->assertSee($this->industrySales->name)->assertDontSee($this->retailSales->name);
        $this->actingAs($this->retailSales->user)->get(SalesMonitoring::getUrl())->assertForbidden();
    }

    public function test_page_switches_team_and_day(): void
    {
        CustomerVisit::factory()->create(['employee_id' => $this->retailSales->id, 'captured_at' => '2026-11-03 10:00:00', 'customer_name' => 'Toko Kemarin']);

        Livewire::actingAs($this->director)->test(SalesMonitoring::class)
            ->assertSee('Sales Industri')
            ->call('selectTeam', $this->retail->id)
            ->assertSee($this->retailSales->name)
            ->assertDontSee('Toko Kemarin')
            ->call('shiftDay', -1)
            ->assertSet('date', '2026-11-03')
            ->assertSee('Toko Kemarin')
            ->call('shiftDay', 5)
            ->assertSet('date', '2026-11-04');
    }

    private function employee(Department $department, PositionLevel $level, ?Employee $supervisor = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
