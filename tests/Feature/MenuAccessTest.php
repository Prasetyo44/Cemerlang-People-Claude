<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Filament\Pages\MenuSettings;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PerformanceReview;
use App\Models\Position;
use App\Models\User;
use App\Services\MenuAccess;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MenuAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $hrd;

    private User $director;

    private User $itTeam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->staff = $this->user(PositionLevel::Staff, [User::ROLE_EMPLOYEE]);
        $this->hrd = $this->user(PositionLevel::Kepala, [User::ROLE_EMPLOYEE, User::ROLE_HRD]);
        $this->director = $this->user(PositionLevel::GeneralManager, [User::ROLE_EMPLOYEE, User::ROLE_DIRECTOR]);
        $this->itTeam = User::factory()->create();
        $this->itTeam->assignRole(User::ROLE_SUPER_ADMIN);
    }

    public function test_a_menu_is_hidden_only_when_every_role_or_the_level_turns_it_off(): void
    {
        MenuAccess::save(
            [User::ROLE_EMPLOYEE => array_diff(array_keys(MenuAccess::FEATURES), ['visits', 'recruitment']), User::ROLE_HRD => array_keys(MenuAccess::FEATURES)],
            [PositionLevel::GeneralManager->value => array_diff(array_keys(MenuAccess::FEATURES), ['payroll'])],
        );

        $this->assertFalse(MenuAccess::allows($this->staff, 'visits'));
        $this->assertTrue(MenuAccess::allows($this->hrd, 'recruitment'), 'Peran HRD masih mengizinkan.');
        $this->assertTrue($this->hrd->can('viewAny', Candidate::class));
        $this->assertFalse(MenuAccess::allows($this->director, 'payroll'), 'Level GM dimatikan.');
        $this->assertTrue(MenuAccess::allows($this->itTeam, 'payroll'), 'Tim IT selalu melihat semua menu.');

        $this->actingAs($this->staff)->get('/kunjungan')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->staff)->get('/penilaian-kinerja')->assertOk();
        $this->flushSession();
        $this->actingAs($this->director)->get('/penggajian')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->director)->get('/aturan-payroll')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->director)->get('/')->assertOk()->assertDontSee('Penggajian');
    }

    public function test_it_team_saves_the_menu_matrix(): void
    {
        $this->actingAs($this->hrd)->get('/menu-per-peran')->assertForbidden();
        $this->flushSession();

        $this->actingAs($this->itTeam);
        $allFeatures = array_keys(MenuAccess::FEATURES);

        Livewire::test(MenuSettings::class)
            ->assertSchemaStateSet(['roles.karyawan' => $allFeatures])
            ->fillForm(['roles.karyawan' => array_values(array_diff($allFeatures, ['performance']))])
            ->call('save')
            ->assertNotified();

        $this->assertSame(['karyawan' => ['performance' => false]], MenuAccess::rules()['roles']);
        $this->assertFalse($this->staff->can('viewAny', PerformanceReview::class));
        $this->assertTrue($this->hrd->can('viewAny', PerformanceReview::class));
    }

    public function test_menu_page_follows_the_position_menu_and_rules_apply_per_position(): void
    {
        MenuAccess::save([], [PositionLevel::Staff->value => array_values(array_diff(array_keys(MenuAccess::FEATURES), ['purchase']))]);
        $operator = Position::factory()->level(PositionLevel::Staff)->create(['name' => 'Operator Spray']);
        $allFeatures = array_keys(MenuAccess::FEATURES);

        $page = Livewire::actingAs($this->itTeam)->test(MenuSettings::class)
            ->assertSee('Berdasarkan jabatan')
            ->assertSee('Operator Spray')
            ->assertSchemaStateSet(["positions.{$operator->id}" => array_values(array_diff($allFeatures, ['purchase']))]);

        $page->fillForm(["positions.{$operator->id}" => array_values(array_diff($allFeatures, ['visits']))])
            ->call('save')
            ->assertNotified();

        $sprayer = $this->user(PositionLevel::Staff, [User::ROLE_EMPLOYEE]);
        $sprayer->employee->update(['position_id' => $operator->id]);

        $this->assertFalse(MenuAccess::allows($sprayer->refresh(), 'visits'), 'Aturan jabatan Operator Spray berlaku.');
        $this->assertTrue(MenuAccess::allows($sprayer, 'purchase'), 'Aturan level lama sudah diganti aturan jabatan.');
        $this->assertSame([], MenuAccess::rules()['levels'], 'Aturan level lama dipindahkan ke tiap jabatan.');

        $operator->update(['name' => 'Operator Spray & Cat']);
        Position::factory()->level(PositionLevel::Kepala)->create(['name' => 'Kepala Gudang Baru']);

        Livewire::actingAs($this->itTeam)->test(MenuSettings::class)
            ->assertSee('Operator Spray &amp; Cat', false)
            ->assertSee('Kepala Gudang Baru')
            ->assertSchemaStateSet(["positions.{$operator->id}" => array_values(array_diff($allFeatures, ['visits']))]);
    }

    /**
     * @param  list<string>  $roles
     */
    private function user(PositionLevel $level, array $roles): User
    {
        $employee = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory()->level($level),
        ]);
        $employee->user->syncRoles($roles);

        return $employee->user;
    }
}
