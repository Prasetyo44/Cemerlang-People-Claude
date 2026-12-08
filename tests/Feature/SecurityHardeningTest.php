<?php

namespace Tests\Feature;

use App\Enums\EmploymentType;
use App\Enums\PayFrequency;
use App\Enums\PositionLevel;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Setting;
use App\Models\User;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Aturan keamanan dari audit Desember 2026: siapa boleh melihat nominal gaji, batas login, dan header keamanan.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private PayrollService $service;

    private User $director;

    private User $finance;

    private User $hrd;

    private User $itAdmin;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-20 10:00:00');
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $this->service = app(PayrollService::class);

        $this->director = $this->employee(PositionLevel::GeneralManager, [User::ROLE_DIRECTOR])->user;
        $this->finance = $this->employee(PositionLevel::Staff, [User::ROLE_FINANCE])->user;
        $this->hrd = $this->employee(PositionLevel::Staff, [User::ROLE_HRD])->user;
        $this->itAdmin = User::factory()->create();
        $this->itAdmin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->staff = $this->employee(PositionLevel::Staff);

        EmployeePayrollProfile::factory()->for($this->staff)->create(['base_salary' => 6_000_000, 'bank_account_number' => '1234567890']);
    }

    public function test_finance_sees_monthly_payroll_only_after_the_director_confirms_it(): void
    {
        $run = $this->service->create(PayFrequency::Monthly, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-28'), $this->director);
        $line = $run->lines()->where('employee_id', $this->staff->id)->sole();

        $this->assertFalse($this->finance->can('view', $run), 'Finance tidak boleh melihat draf penggajian.');
        $this->assertFalse($this->finance->can('view', $line));
        $this->actingAs($this->finance)->get('/penggajian')->assertOk()->assertDontSee($run->code);
        $this->get('/penggajian/'.$run->id)->assertNotFound();
        $this->get(route('payslips.print', $line))->assertForbidden();

        $this->service->finalize($run, $this->director);

        $this->assertTrue($this->finance->can('view', $run->refresh()));
        $this->get('/penggajian')->assertOk()->assertSee($run->code);
        $this->get('/penggajian/'.$run->id)->assertOk();
        $this->get(route('payslips.print', $line))->assertOk();
    }

    public function test_it_admin_cannot_see_daily_worker_wages_but_hrd_can(): void
    {
        $worker = $this->employee(PositionLevel::Staff, [], ['employment_type' => EmploymentType::DailyWorker]);
        EmployeePayrollProfile::factory()->for($worker)->create(['base_salary' => 0, 'daily_wage' => 150_000, 'bank_account_number' => '1234567890']);
        $this->travelTo('2026-11-05 07:30:00');
        $run = $this->service->create(PayFrequency::Weekly, CarbonImmutable::parse('2026-10-29'), CarbonImmutable::parse('2026-10-29'), CarbonImmutable::parse('2026-11-07'), $this->hrd);

        $this->assertTrue($this->hrd->handlesDailyWorkerPay());
        $this->assertTrue($this->hrd->can('view', $run));
        $this->actingAs($this->hrd)->get('/penggajian/'.$run->id)->assertOk();

        $this->assertFalse($this->itAdmin->handlesDailyWorkerPay());
        $this->assertFalse($this->itAdmin->can('viewAny', PayrollRun::class));
        $this->assertFalse($this->itAdmin->can('view', $run));
        $this->assertFalse(PayrollService::canManage($this->itAdmin, PayFrequency::Weekly));
        $this->actingAs($this->itAdmin)->get('/penggajian')->assertForbidden();
        $this->get('/penggajian/'.$run->id)->assertForbidden();
        $this->get('/rekap-harian-lepas')->assertForbidden();
    }

    public function test_one_address_cannot_guess_passwords_for_many_accounts(): void
    {
        Setting::put('auth.max_failed_logins_per_ip', 8);

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->postJson(route('api.v1.auth.login'), ['login' => 'tebak-'.$attempt.'@contoh.id', 'password' => 'salah-sekali', 'device_id' => 'hp-x'])
                ->assertStatus(422);
        }

        $this->postJson(route('api.v1.auth.login'), ['login' => 'akun-lain@contoh.id', 'password' => 'salah-sekali', 'device_id' => 'hp-x'])
            ->assertStatus(429);
    }

    public function test_phone_token_stops_working_when_the_employee_is_deactivated(): void
    {
        $this->staff->user->update(['password' => 'rahasia123']);
        $token = $this->postJson(route('api.v1.auth.login'), ['login' => $this->staff->nik, 'password' => 'rahasia123', 'device_id' => 'hp-staff'])
            ->assertOk()->json('token');
        $headers = ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'hp-staff'];

        $this->getJson(route('api.v1.me'), $headers)->assertOk();

        $this->staff->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->getJson(route('api.v1.me'), $headers)->assertForbidden();
    }

    public function test_phone_login_expires_after_the_days_set_by_it(): void
    {
        Setting::put('auth.mobile_token_days', 30);
        $this->staff->user->update(['password' => 'rahasia123']);
        $token = $this->postJson(route('api.v1.auth.login'), ['login' => $this->staff->nik, 'password' => 'rahasia123', 'device_id' => 'hp-staff'])
            ->assertOk()->json('token');
        $headers = ['Authorization' => 'Bearer '.$token, 'X-Device-Id' => 'hp-staff'];

        $this->assertSame('2026-12-20', $this->staff->user->tokens()->sole()->expires_at->toDateString());
        $this->getJson(route('api.v1.me'), $headers)->assertOk();

        $this->travelTo('2026-12-21 10:00:00');
        $this->app['auth']->forgetGuards();

        $this->getJson(route('api.v1.me'), $headers)->assertUnauthorized();
    }

    public function test_pages_send_basic_security_headers(): void
    {
        $this->get(route('careers.index'))
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->postJson(route('api.v1.auth.login'), [])->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * @param  list<string>  $roles
     * @param  array<string, mixed>  $attributes
     */
    private function employee(PositionLevel $level, array $roles = [], array $attributes = []): Employee
    {
        $employee = Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory()->level($level),
            ...$attributes,
        ]);

        foreach ($roles as $role) {
            $employee->user->assignRole($role);
        }

        return $employee;
    }
}
