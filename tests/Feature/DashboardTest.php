<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\AttendanceTrendChart;
use App\Filament\Widgets\AwayThisWeekWidget;
use App\Filament\Widgets\MyOverviewStats;
use App\Filament\Widgets\MyRecentRequestsWidget;
use App\Filament\Widgets\PendingApprovalsWidget;
use App\Filament\Widgets\TodayAttendanceStats;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-04 10:00:00');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);
        $this->travelTo('2026-11-04 10:00:00');
    }

    public function test_greeting_follows_the_time_of_day(): void
    {
        $this->assertSame('Selamat pagi', Dashboard::greeting(7));
        $this->assertSame('Selamat siang', Dashboard::greeting(12));
        $this->assertSame('Selamat sore', Dashboard::greeting(16));
        $this->assertSame('Selamat malam', Dashboard::greeting(20));
    }

    public function test_staff_sees_personal_summary_but_no_team_widgets(): void
    {
        $this->actingAs($this->demoUser('joko'));

        $this->get('/')->assertOk()->assertSee('Selamat pagi, Joko')->assertSee('Ajukan cuti / izin');

        $this->assertTrue(MyOverviewStats::canView());
        $this->assertFalse(TodayAttendanceStats::canView());
        $this->assertFalse(AttendanceTrendChart::canView());
        $this->assertFalse(PendingApprovalsWidget::canView());

        Livewire::test(MyOverviewStats::class)->assertSee('Masuk 07:')->assertSee('Sisa cuti 2026')->assertSee('2 cuti/izin');
        Livewire::test(MyRecentRequestsWidget::class)->assertSee('Cuti Tahunan')->assertSee('Koreksi Absensi');
    }

    public function test_supervisor_sees_team_and_can_act_on_pending_approvals(): void
    {
        $this->actingAs($this->demoUser('rina'));

        $this->assertTrue(TodayAttendanceStats::canView());
        $this->assertTrue(PendingApprovalsWidget::canView());

        Livewire::test(TodayAttendanceStats::class)->assertSee('Tim Anda hari ini');
        Livewire::test(PendingApprovalsWidget::class)->assertSee('Joko Susilo')->assertSee('Lihat semua');
        Livewire::test(AttendanceTrendChart::class)->assertOk();
    }

    public function test_hrd_sees_everyone_and_who_is_away(): void
    {
        $this->actingAs($this->demoUser('dewi'));

        Livewire::test(TodayAttendanceStats::class)->assertSee('Seluruh karyawan hari ini');
        Livewire::test(AwayThisWeekWidget::class)->assertSee('Fajar Nugroho')->assertSee('Joko Susilo');
    }

    public function test_it_account_without_employee_record_can_open_the_dashboard(): void
    {
        $this->actingAs($this->demoUser('it'));

        $this->get('/')->assertOk();
        $this->assertFalse(MyOverviewStats::canView());
    }

    private function demoUser(string $name): User
    {
        return User::query()->where('email', "{$name}@demo.cemerlang.test")->sole();
    }
}
