<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->it = User::factory()->create();
        $this->it->assignRole(User::ROLE_SUPER_ADMIN);
    }

    public function test_two_factor_is_off_by_default_so_nobody_is_forced(): void
    {
        $director = User::factory()->create();
        $director->assignRole(User::ROLE_DIRECTOR);

        $this->assertSame([], Setting::get('security.two_factor_roles'));
        $this->assertFalse($director->requiresTwoFactor());
        $this->actingAs($director)->get(Dashboard::getUrl())->assertOk();
    }

    public function test_it_can_require_it_for_chosen_roles_and_users_are_sent_to_their_profile(): void
    {
        Livewire::actingAs($this->it)->test(GeneralSettings::class)
            ->set('data.security_two_factor_roles', [User::ROLE_DIRECTOR])
            ->call('save')
            ->assertHasNoErrors();

        $director = User::factory()->create();
        $director->assignRole(User::ROLE_DIRECTOR);

        $this->actingAs($director)->get(Dashboard::getUrl())->assertRedirect(route('filament.admin.auth.profile'));
        $this->flushSession();
        $this->actingAs($director)->get(route('filament.admin.auth.profile'))->assertOk();

        $director->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $this->flushSession();
        $this->actingAs($director->refresh())->get(Dashboard::getUrl())->assertOk();
        $this->assertNotSame('JBSWY3DPEHPK3PXP', $director->getRawOriginal('app_authentication_secret'), 'Rahasia disimpan terenkripsi.');
    }

    public function test_it_team_resets_a_lost_phone_and_role_changes_are_recorded(): void
    {
        $finance = User::factory()->create(['name' => 'Maya Finance']);
        $finance->assignRole(User::ROLE_FINANCE);
        $finance->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

        Livewire::actingAs($this->it)->test(ListUsers::class)
            ->callTableAction('resetTwoFactor', $finance)
            ->assertNotified('Verifikasi 2 langkah direset.');

        $this->assertFalse($finance->refresh()->hasTwoFactor());

        Livewire::actingAs($this->it)->test(EditUser::class, ['record' => $finance->getRouteKey()])
            ->fillForm(['roles' => [Role::findByName(User::ROLE_DIRECTOR)->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $change = Activity::query()->where('description', 'Peran akun diubah')->sole();
        $this->assertSame(['roles' => User::ROLE_FINANCE], $change->properties['old']);
        $this->assertSame(['roles' => User::ROLE_DIRECTOR], $change->properties['attributes']);
        $this->assertSame($this->it->id, $change->causer_id);
    }
}
