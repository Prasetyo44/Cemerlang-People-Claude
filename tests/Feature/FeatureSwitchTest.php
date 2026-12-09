<?php

namespace Tests\Feature;

use App\Enums\PositionLevel;
use App\Filament\Pages\FeatureSettings;
use App\Filament\Pages\MenuSettings;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobVacancy;
use App\Models\Position;
use App\Models\PurchaseRequest;
use App\Models\SecurityGuard;
use App\Models\User;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class FeatureSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $itTeam;

    private User $hrd;

    private User $director;

    private Employee $head;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->itTeam = User::factory()->create();
        $this->itTeam->assignRole(User::ROLE_SUPER_ADMIN);
        $this->hrd = $this->employee(PositionLevel::Kepala, [User::ROLE_EMPLOYEE, User::ROLE_HRD])->user;
        $this->director = $this->employee(PositionLevel::GeneralManager, [User::ROLE_EMPLOYEE, User::ROLE_DIRECTOR])->user;
        $this->head = $this->employee(PositionLevel::Kepala, [User::ROLE_EMPLOYEE]);
    }

    public function test_every_menu_feature_appears_once_on_the_feature_page(): void
    {
        $grouped = array_merge(...array_values(FeatureSwitch::GROUPS));

        $this->assertEqualsCanonicalizing(array_keys(MenuAccess::FEATURES), $grouped);
        $this->assertSame(count($grouped), count(array_unique($grouped)));
    }

    public function test_only_the_system_owner_opens_and_saves_the_feature_page(): void
    {
        $this->actingAs($this->hrd)->get('/fitur-aktif')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->director)->get('/fitur-aktif')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->itTeam)->get('/fitur-aktif')->assertOk()->assertSee('Selalu aktif');

        Livewire::actingAs($this->hrd)->test(FeatureSettings::class)->assertForbidden();

        Livewire::actingAs($this->itTeam)->test(FeatureSettings::class)
            ->assertSchemaStateSet(['features.purchase' => true, 'features.recruitment' => true])
            ->fillForm(['features.purchase' => false])
            ->call('save')
            ->assertNotified();

        $this->assertSame(['purchase'], FeatureSwitch::disabled());
        $change = Activity::query()->where('description', 'Fitur Aktif: Purchase')->sole();
        $this->assertSame('Nonaktif', $change->properties['attributes']['value']);
        $this->assertSame('Aktif', $change->properties['old']['value']);
        $this->assertSame($this->itTeam->id, $change->causer_id);

        Livewire::actingAs($this->itTeam)->test(FeatureSettings::class)
            ->fillForm(['features.purchase' => true])
            ->call('save');

        $this->assertSame([], FeatureSwitch::disabled());
        $this->assertSame(2, Activity::query()->where('description', 'Fitur Aktif: Purchase')->count());
    }

    public function test_a_disabled_feature_disappears_for_everyone_on_web_and_phone(): void
    {
        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['purchase'])));

        $this->assertFalse(MenuAccess::allows($this->itTeam, 'purchase'), 'Tim IT pun tidak melihat fitur yang dimatikan.');
        $this->assertFalse($this->head->user->can('viewAny', PurchaseRequest::class));

        $this->actingAs($this->itTeam)->get('/purchase')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->itTeam)->get('/')->assertOk()->assertDontSee('Purchase');
        $this->flushSession();
        Livewire::actingAs($this->itTeam)->test(MenuSettings::class)->assertSee('Purchase (dimatikan di Fitur Aktif)');

        $this->onPhone($this->head)->getJson(route('api.v1.me'))
            ->assertOk()
            ->assertJsonPath('data.features.purchase', false)
            ->assertJsonPath('data.features.overtime', true);
        $this->onPhone($this->head)->getJson(route('api.v1.purchases.index'))
            ->assertForbidden()
            ->assertJsonPath('code', 'feature_disabled')
            ->assertJsonPath('message', 'Fitur Purchase sedang dinonaktifkan oleh Tim IT.');
        $this->onPhone($this->head)->getJson(route('api.v1.overtime.index'))->assertOk();

        FeatureSwitch::save(array_keys(MenuAccess::FEATURES));

        $this->onPhone($this->head)->getJson(route('api.v1.purchases.index'))->assertOk();
        $this->onPhone($this->head)->getJson(route('api.v1.me'))->assertJsonPath('data.features.purchase', true);
    }

    public function test_phone_menus_follow_the_menu_per_role_rules_too(): void
    {
        MenuAccess::save([User::ROLE_EMPLOYEE => array_values(array_diff(array_keys(MenuAccess::FEATURES), ['loans']))], []);

        $this->onPhone($this->head)->getJson(route('api.v1.me'))->assertJsonPath('data.features.loans', false);
        $this->onPhone($this->head)->getJson(route('api.v1.loans.index'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Menu Kasbon tidak tersedia untuk akun Anda.');
    }

    public function test_public_career_page_is_gone_while_recruitment_is_off(): void
    {
        $vacancy = JobVacancy::factory()->create(['department_id' => Department::factory(), 'position_id' => Position::factory()]);
        $this->get(route('careers.index'))->assertOk();

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['recruitment', 'guest_visits'])));

        $this->get(route('careers.index'))->assertNotFound();
        $this->get(route('careers.show', $vacancy))->assertNotFound();
        $this->get(route('guest-visit.form'))->assertNotFound();
    }

    public function test_security_guards_cannot_log_in_on_the_phone_while_security_is_off(): void
    {
        $guard = User::factory()->create(['password' => 'rahasia123']);
        $guard->assignRole(User::ROLE_SECURITY);
        SecurityGuard::factory()->create(['user_id' => $guard->id, 'guard_code' => 'SEC-0009']);
        $login = ['login' => 'SEC-0009', 'password' => 'rahasia123', 'device_id' => 'hp-pos', 'device_name' => 'Pos 1'];

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['security'])));
        $this->postJson(route('api.v1.auth.login'), $login)->assertForbidden()->assertJsonPath('code', 'feature_disabled');

        FeatureSwitch::save(array_keys(MenuAccess::FEATURES));
        $this->postJson(route('api.v1.auth.login'), $login)->assertOk()->assertJsonPath('guard.features.security', true);
    }

    /**
     * @param  list<string>  $roles
     */
    private function employee(PositionLevel $level, array $roles): Employee
    {
        $employee = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory()->level($level),
        ]);
        $employee->user->syncRoles($roles);

        return $employee;
    }

    private function onPhone(Employee $employee): static
    {
        $employee->user->device()->firstOrCreate([], ['device_id' => 'hp-satu']);

        return $this->actingAs($employee->user, 'sanctum')->withHeader('X-Device-Id', 'hp-satu');
    }
}
