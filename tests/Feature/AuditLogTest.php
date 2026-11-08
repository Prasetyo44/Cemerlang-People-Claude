<?php

namespace Tests\Feature;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $it;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->it = User::factory()->create(['name' => 'Prasetyo IT']);
        $this->it->assignRole(User::ROLE_SUPER_ADMIN);
        $this->director = Employee::factory()->create(['user_id' => User::factory()])->user;
        $this->director->assignRole(User::ROLE_DIRECTOR);
    }

    public function test_it_team_sees_who_changed_what_with_old_and_new_values(): void
    {
        $employee = Employee::factory()->create(['name' => 'Rina Kasir', 'phone' => '0811111']);
        $hrd = User::factory()->create(['name' => 'Dewi HRD']);
        $hrd->assignRole(User::ROLE_HRD);

        $this->actingAs($hrd);
        $employee->update(['phone' => '0822222']);
        Setting::put('overtime.meal_allowance', 20_000);

        $change = Activity::query()->where('subject_type', $employee->getMorphClass())->where('event', 'updated')->sole();
        $this->assertSame('No HP: 0811111 → 0822222', ActivityLogResource::summary($change));

        Livewire::actingAs($this->it)->test(ListActivityLogs::class)
            ->assertCanSeeTableRecords([$change])
            ->assertSee('Dewi HRD')
            ->assertSee('Rina Kasir')
            ->assertSee('Pengaturan')
            ->assertSee('overtime.meal_allowance')
            ->filterTable('subject_type', Employee::class)
            ->assertCanSeeTableRecords([$change])
            ->assertDontSee('overtime.meal_allowance');
    }

    public function test_salary_amounts_in_the_history_are_only_visible_to_directors(): void
    {
        $profile = EmployeePayrollProfile::factory()->create(['base_salary' => 5_000_000])->refresh();
        $this->actingAs($this->director);
        $profile->update(['base_salary' => 7_500_000]);

        $change = Activity::query()->where('subject_type', $profile->getMorphClass())->where('event', 'updated')->sole();

        $this->actingAs($this->it);
        $this->assertStringNotContainsString('7500000', ActivityLogResource::summary($change));
        $this->assertStringContainsString('Disembunyikan', ActivityLogResource::summary($change));

        $this->actingAs($this->director);
        $this->assertSame('Gaji pokok: 5000000 → 7500000', ActivityLogResource::summary($change));
    }

    public function test_history_is_read_only_and_closed_to_hrd_and_employees(): void
    {
        $hrd = User::factory()->create();
        $hrd->assignRole(User::ROLE_HRD);

        $this->assertTrue(ActivityLogResource::canViewAny() === false);
        $this->actingAs($hrd)->get(ActivityLogResource::getUrl())->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->director)->get(ActivityLogResource::getUrl())->assertOk();
        $this->flushSession();
        $this->actingAs($this->it)->get(ActivityLogResource::getUrl())->assertOk()->assertSee('Riwayat Perubahan');

        $this->assertFalse(ActivityLogResource::canCreate());
        $this->assertFalse(ActivityLogResource::canDeleteAny());
    }

    public function test_dates_are_shown_in_local_time(): void
    {
        $this->actingAs($this->it);
        $employee = Employee::factory()->create()->refresh();
        $employee->update(['join_date' => '2026-01-02']);

        $change = Activity::query()->where('subject_type', $employee->getMorphClass())->where('event', 'updated')->sole();

        $this->assertStringContainsString('Tanggal masuk:', ActivityLogResource::summary($change));
        $this->assertStringContainsString('→ 02/01/2026', ActivityLogResource::summary($change));
    }

    public function test_setting_changes_are_recorded_with_old_and_new_value(): void
    {
        $this->actingAs($this->it);
        Setting::put('overtime.meal_allowance', 20_000);
        Setting::put('overtime.meal_allowance', 20_000);

        $change = Activity::query()->where('log_name', Setting::LOG_NAME)->sole();

        $this->assertNull($change->subject_id, 'Kunci pengaturan berupa teks, jadi tidak disimpan sebagai subject.');
        $this->assertSame('Nilai: 15000 → 20000', ActivityLogResource::summary($change));
        $this->assertSame('Pengaturan', ActivityLogResource::subjectLabel($change));

        Livewire::actingAs($this->it)->test(ListActivityLogs::class)
            ->filterTable('subject_type', Setting::class)
            ->assertCanSeeTableRecords([$change])
            ->assertSee('overtime.meal_allowance');
    }

    public function test_passwords_are_never_recorded(): void
    {
        $this->actingAs($this->it);
        $this->director->update(['password' => 'rahasia-baru-123', 'name' => 'Direktur Baru']);

        $change = Activity::query()->where('subject_type', $this->director->getMorphClass())->where('event', 'updated')->sole();

        $this->assertArrayNotHasKey('password', $change->properties['attributes']);
        $this->assertSame('Direktur Baru', $change->properties['attributes']['name']);
    }
}
