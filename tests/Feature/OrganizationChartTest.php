<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use App\Services\OrganizationChart;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationChartTest extends TestCase
{
    use RefreshDatabase;

    private Department $ink;

    private Department $qc;

    private Employee $director;

    private Employee $manager;

    private Employee $head;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->ink = Department::factory()->create(['name' => 'Tinta', 'code' => 'TNT']);
        $this->qc = Department::factory()->create(['name' => 'QC Tinta', 'code' => 'QCT', 'parent_id' => $this->ink->id]);
        $board = Department::factory()->create(['name' => 'Direksi', 'code' => 'DIR']);

        $this->director = $this->employee($board, PositionLevel::Director, null, 'Budi');
        $this->manager = $this->employee($this->ink, PositionLevel::Manager, $this->director, 'Andi');
        $this->head = $this->employee($this->qc, PositionLevel::Kepala, $this->manager, 'Rina');
        $this->staff = $this->employee($this->qc, PositionLevel::Staff, $this->head, 'Joko');
        $this->employee($this->qc, PositionLevel::Staff, $this->head, 'Keluar')->update(['is_active' => false]);
    }

    public function test_people_tree_follows_supervisors_and_department_filter(): void
    {
        $chart = app(OrganizationChart::class);

        $tree = $chart->people();
        $this->assertSame(4, $tree['total']);
        $this->assertCount(1, $tree['roots']);
        $this->assertSame('Budi', $tree['roots'][0]['name']);
        $this->assertSame(3, $tree['roots'][0]['team_size']);
        $this->assertSame('Joko', $tree['roots'][0]['children'][0]['children'][0]['children'][0]['name']);

        // Filter departemen Tinta ikut sub-departemen QC; Andi menjadi puncak karena atasannya di luar.
        $filtered = $chart->people($this->ink->id);
        $this->assertSame(3, $filtered['total']);
        $this->assertSame('Andi', $filtered['roots'][0]['name']);

        $departments = $chart->departments();
        $ink = collect($departments)->firstWhere('name', 'Tinta');
        $this->assertSame(3, $ink['total']);
        $this->assertSame('Andi', $ink['head']['name']);
        $this->assertSame('Rina', $ink['children'][0]['head']['name']);

        $this->manager->update(['department_id' => $this->qc->id]);
        $ink = collect(app(OrganizationChart::class)->departments())->firstWhere('name', 'Tinta');
        $this->assertSame('Andi', $ink['head']['name']);
    }

    public function test_supervisor_loop_does_not_hide_anyone(): void
    {
        $this->manager->update(['supervisor_id' => $this->staff->id]);

        $tree = app(OrganizationChart::class)->people();
        $names = [];
        $walk = function (array $nodes) use (&$walk, &$names): void {
            foreach ($nodes as $node) {
                $names[] = $node['name'];
                $walk($node['children']);
            }
        };
        $walk($tree['roots']);

        $this->assertEqualsCanonicalizing(['Budi', 'Andi', 'Rina', 'Joko'], $names);
    }

    public function test_page_for_employees_warning_for_hrd_api_and_feature_switch(): void
    {
        $this->actingAs($this->staff->user);
        $this->get(route('filament.admin.pages.struktur-organisasi'))->assertOk()->assertSee('Rina')->assertDontSee('belum punya atasan langsung');

        $hrd = User::factory()->create();
        $hrd->assignRole(User::ROLE_HRD);
        $this->employee($this->qc, PositionLevel::Staff, null, 'Tanpa Atasan');
        $this->actingAs($hrd);
        $this->get(route('filament.admin.pages.struktur-organisasi'))->assertOk()->assertSee('belum punya atasan langsung')->assertSee('Tanpa Atasan');

        $this->staff->user->device()->create(['device_id' => 'hp-joko']);
        $phone = fn () => $this->actingAs($this->staff->user, 'sanctum')->withHeader('X-Device-Id', 'hp-joko');
        $phone()->getJson(route('api.v1.org-chart', ['department_id' => $this->qc->id]))->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('data.0.name', 'Rina');

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['org_chart'])));
        $phone()->getJson(route('api.v1.org-chart'))->assertForbidden();
        $this->actingAs($this->staff->user, 'web');
        $this->get(route('filament.admin.pages.struktur-organisasi'))->assertForbidden();
    }

    private function employee(Department $department, PositionLevel $level, ?Employee $supervisor, string $name): Employee
    {
        return Employee::factory()->create([
            'name' => $name,
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
