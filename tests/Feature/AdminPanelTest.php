<?php

namespace Tests\Feature;

use App\Enums\ApproverType;
use App\Enums\PositionLevel;
use App\Enums\RequestKind;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Resources\ApprovalRules\ApprovalRuleResource;
use App\Filament\Resources\ApprovalRules\Pages\CreateApprovalRule;
use App\Filament\Resources\AttendanceMachines\AttendanceMachineResource;
use App\Filament\Resources\AttendanceMachines\Pages\ManageAttendanceMachines;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\ApprovalRule;
use App\Models\AttendanceMachine;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_login_page_and_panel_show_the_copyright_owner(): void
    {
        $this->get(route('filament.admin.auth.login'))->assertOk()->assertSee('Prasetyo Utomo. Ichiban HRIS. Hak cipta dilindungi.');

        $user = User::factory()->create();
        $user->assignRole(User::ROLE_HRD);
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Prasetyo Utomo. Ichiban HRIS. Hak cipta dilindungi.')
            ->assertSee('images/ichiban-logo.png', false)
            ->assertSee('favicon.png', false)
            ->assertDontSee('Cemerlang People');
    }

    public function test_it_team_can_open_every_main_page(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPER_ADMIN));

        foreach ([
            '/',
            EmployeeResource::getUrl('index'),
            EmployeeResource::getUrl('create'),
            EmployeeRequestResource::getUrl('index'),
            AttendanceResource::getUrl('index'),
            ApprovalInbox::getUrl(),
            ApprovalRuleResource::getUrl('index'),
            ApprovalRuleResource::getUrl('create'),
            UserResource::getUrl('index'),
            '/cabang', '/departemen', '/jabatan', '/shift', '/hari-libur', '/jenis-cuti', '/saldo-cuti', '/mesin-absensi',
            '/pengumuman', '/laporan', '/inventaris', '/peminjaman-inventaris', '/stok-atk', '/bon-atk', '/tiket-perbaikan', '/purchase', '/penilaian-kinerja', '/rancangan-kpi', '/rancangan-kpi/buat', '/rekrutmen', '/menu-per-peran', '/security-pihak-ketiga', '/absensi-security', '/tutup-periode', '/cuti-bersama', '/lembur', '/rekap-lembur', '/aturan-lembur', '/pengaturan-umum', '/penomoran-dokumen', '/reimbursement', '/kunjungan', '/slip-gaji',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_regular_employee_cannot_open_settings_or_accounts(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_EMPLOYEE));

        $this->get(EmployeeRequestResource::getUrl('index'))->assertOk();
        $this->get(ApprovalRuleResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get('/lembur')->assertOk();
        $this->get('/rekap-lembur')->assertForbidden();
        $this->get('/aturan-lembur')->assertForbidden();
        $this->get('/pengaturan-umum')->assertForbidden();
    }

    public function test_hrd_cannot_manage_accounts(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_HRD));

        $this->get(ApprovalRuleResource::getUrl('index'))->assertOk();
        $this->get(ApprovalRuleResource::getUrl('create'))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
    }

    public function test_hrd_can_only_view_approval_rules_while_the_it_team_keeps_full_control(): void
    {
        $rule = ApprovalRule::query()->create(['name' => 'Cuti staf', 'request_kind' => RequestKind::Leave, 'priority' => 0, 'is_active' => true]);
        $hrd = $this->userWithRole(User::ROLE_HRD);

        $this->assertTrue($hrd->can('view', $rule));
        $this->assertFalse($hrd->can('update', $rule));
        $this->assertFalse($hrd->can('delete', $rule));
        $this->actingAs($hrd)->get(ApprovalRuleResource::getUrl('edit', ['record' => $rule]))->assertForbidden();

        $it = $this->userWithRole(User::ROLE_SUPER_ADMIN);
        $this->assertTrue($it->can('update', $rule));
        $this->actingAs($it)->get(ApprovalRuleResource::getUrl('edit', ['record' => $rule]))->assertOk();
    }

    public function test_it_team_creates_an_approval_rule_with_ordered_steps(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPER_ADMIN));
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateApprovalRule::class)
            ->fillForm([
                'name' => 'Cuti manajer',
                'request_kind' => RequestKind::Leave->value,
                'priority' => 0,
                'is_active' => true,
                'steps' => [
                    ['label' => 'Atasan', 'approver_type' => ApproverType::Supervisor->value],
                    ['label' => 'GM/Direksi', 'approver_type' => ApproverType::FirstSupervisorAtLevel->value, 'position_level' => PositionLevel::GeneralManager->value],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $rule = ApprovalRule::with('steps')->firstWhere('name', 'Cuti manajer');
        $this->assertSame(['Atasan', 'GM/Direksi'], $rule->steps->pluck('label')->all());
        $this->assertSame(PositionLevel::GeneralManager, $rule->steps[1]->position_level);
    }

    public function test_deactivating_an_account_signs_it_out_of_the_phone_app(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPER_ADMIN));
        $staff = $this->userWithRole(User::ROLE_EMPLOYEE);
        $staff->createToken('hp');

        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($staff->refresh()->is_active);
        $this->assertSame(0, $staff->tokens()->count());
        $this->assertNotNull($staff->getAuthPassword(), 'Kata sandi lama tetap dipakai bila kolom dikosongkan.');
    }

    public function test_it_team_downloads_a_bridge_config_with_a_fresh_key(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPER_ADMIN));
        $machine = AttendanceMachine::factory()->create(['serial_number' => 'BRM9174960808', 'ip_address' => '192.168.2.6']);
        $oldKey = $machine->rotateApiKey();

        Livewire::test(ManageAttendanceMachines::class)
            ->callTableAction('downloadConfig', $machine)
            ->assertFileDownloaded('config.json');

        $config = AttendanceMachineResource::bridgeConfig($machine, 'contoh');
        $this->assertFalse($machine->refresh()->acceptsApiKey($oldKey), 'Kunci lama tidak berlaku lagi.');
        $this->assertSame(route('api.v1.machine.logs'), $config['api_url']);
        $this->assertSame('BRM9174960808', $config['expected_serial']);
    }

    public function test_tables_stack_into_cards_on_phone_screens(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPER_ADMIN));

        $this->get(AttendanceResource::getUrl('index'))->assertOk()->assertSee('fi-ta-table-stacked-on-mobile', false);
        $this->get(EmployeeRequestResource::getUrl('index'))->assertOk()->assertSee('fi-ta-table-stacked-on-mobile', false);
    }

    public function test_empty_approval_inbox_shows_a_friendly_message(): void
    {
        $this->actingAs($this->userWithRole(User::ROLE_SUPER_ADMIN));

        Livewire::test(ApprovalInbox::class)
            ->assertSee('Tidak ada yang menunggu persetujuan Anda')
            ->assertSee('Semua pengajuan sudah diproses.');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Employee::factory()->create(['user_id' => $user->id]);

        return $user;
    }
}
