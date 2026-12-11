<?php

namespace Tests\Feature;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\PositionLevel;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\PpeIssuances\Pages\ListPpeIssuances;
use App\Filament\Resources\SafetyIncidents\Pages\ListSafetyIncidents;
use App\Filament\Resources\SafetyIncidents\Pages\ViewSafetyIncident;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\PpeIssuance;
use App\Models\SafetyIncident;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use App\Services\SafetyService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private User $director;

    private Employee $officer;

    private Employee $head;

    private Employee $operator;

    private Employee $colleague;

    private Employee $warehouse;

    private SafetyService $service;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(SafetyService::class);

        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->director = User::factory()->create();
        $this->director->assignRole(User::ROLE_DIRECTOR);

        $hse = Department::factory()->create(['name' => 'HSE']);
        $production = Department::factory()->create(['name' => 'Produksi']);
        Setting::put('safety.officer_department_ids', [$hse->id]);

        $this->officer = $this->employee(PositionLevel::Staff, $hse);
        $this->head = $this->employee(PositionLevel::Kepala, $production);
        $this->operator = $this->employee(PositionLevel::Staff, $production, $this->head);
        $this->colleague = $this->employee(PositionLevel::Staff, $production, $this->head);
        $this->warehouse = $this->employee(PositionLevel::Staff, Department::factory()->create(['name' => 'Gudang']));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_employee_reports_an_accident_from_the_phone_with_photos_and_officers_supervisor_and_directors_are_notified(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->operator->user->device()->create(['device_id' => 'hp-op']);

        $this->actingAs($this->operator->user, 'sanctum')->withHeader('X-Device-Id', 'hp-op')
            ->getJson('/api/v1/safety/options')
            ->assertOk()
            ->assertJsonCount(5, 'severities')
            ->assertJsonFragment(['name' => $this->colleague->name])
            ->assertJsonMissing(['name' => $this->warehouse->name]);
        $this->getJson('/api/v1/safety/options?q='.urlencode(mb_substr($this->warehouse->name, 0, 5)))->assertJsonFragment(['name' => $this->warehouse->name]);

        $this->postJson('/api/v1/safety/incidents', [
            'severity' => IncidentSeverity::LostTime->value,
            'occurred_at' => '2026-11-04 09:30:00',
            'location' => 'Mesin filling line 2',
            'employee_id' => $this->colleague->id,
            'description' => 'Tangan terjepit konveyor saat membersihkan.',
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertCreated()->assertJsonPath('data.code', 'K3/202611/0001')->assertJsonPath('data.photo_count', 2);

        $incident = SafetyIncident::query()->sole();
        $this->assertSame($this->colleague->department_id, $incident->department_id);
        $this->assertSame(IncidentStatus::Reported, $incident->status);
        foreach ([$this->hrd, $this->officer->user, $this->head->user, $this->director] as $user) {
            Notification::assertSentTo($user, ActivityNotice::class);
        }
        Notification::assertNotSentTo($this->warehouse->user, ActivityNotice::class);

        $this->getJson('/api/v1/safety/incidents')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_report_rules(): void
    {
        $base = ['occurred_at' => '2026-11-04 09:00', 'location' => 'Gudang', 'description' => 'Hampir tertimpa palet dari forklift.'];

        $this->assertRefused(fn () => $this->service->report([...$base, 'severity' => 'p3k'], [], $this->operator->user));
        $this->assertRefused(fn () => $this->service->report([...$base, 'severity' => 'hampir_celaka', 'occurred_at' => '2026-11-05 09:00'], [], $this->operator->user));
        $this->assertRefused(fn () => $this->service->report([...$base, 'severity' => 'hampir_celaka', 'description' => 'licin'], [], $this->operator->user));

        $nearMiss = $this->service->report([...$base, 'severity' => 'hampir_celaka'], [], $this->operator->user);
        $this->assertNull($nearMiss->employee_id);
        $this->assertSame($this->operator->department_id, $nearMiss->department_id);
    }

    public function test_officer_follows_up_and_closes_and_only_officers_may(): void
    {
        Notification::fake();
        $incident = $this->service->report(['occurred_at' => '2026-11-04 09:00', 'location' => 'Gudang', 'severity' => 'berobat', 'employee_id' => $this->operator->id, 'description' => 'Pinggang terkilir mengangkat karung.'], [], $this->operator->user);

        $this->assertRefused(fn () => $this->service->followUp($incident, ['root_cause' => 'x'], $this->head->user));
        $this->assertRefused(fn () => $this->service->close($incident, $this->officer->user));

        $this->service->followUp($incident, ['severity' => 'hilang_hari_kerja', 'lost_days' => 3, 'root_cause' => 'Mengangkat 50 kg sendirian', 'corrective_action' => 'Karung 50 kg diangkat dua orang atau pakai troli'], $this->officer->user);
        $this->assertSame(IncidentStatus::InProgress, $incident->fresh()->status);
        $this->assertSame(IncidentSeverity::LostTime, $incident->fresh()->severity);

        $this->service->close($incident->fresh(), $this->officer->user);
        $this->assertSame(IncidentStatus::Closed, $incident->fresh()->status);
        $this->assertRefused(fn () => $this->service->followUp($incident->fresh(), [], $this->officer->user));

        $stats = SafetyService::stats(CarbonImmutable::parse('2026-11-14'));
        $this->assertSame(10, $stats['days_without_lost_time']);
        $this->assertSame(1, $stats['this_year']);
        $this->assertSame(3, $stats['lost_days']);
        $this->assertSame(0, $stats['open']);
    }

    public function test_who_sees_which_reports_on_the_web(): void
    {
        $mine = $this->service->report(['occurred_at' => '2026-11-04 09:00', 'location' => 'Produksi', 'severity' => 'p3k', 'employee_id' => $this->colleague->id, 'description' => 'Tergores pisau cutter saat membuka karton.'], [], $this->operator->user);
        $other = $this->service->report(['occurred_at' => '2026-11-04 09:00', 'location' => 'Gudang', 'severity' => 'hampir_celaka', 'description' => 'Forklift hampir menabrak rak penyimpanan.'], [], $this->warehouse->user);

        $this->actingAs($this->operator->user);
        Livewire::test(ListSafetyIncidents::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other])->assertActionVisible('report');
        Livewire::test(ViewSafetyIncident::class, ['record' => $mine->id])->assertActionHidden('followUp');

        $this->actingAs($this->officer->user);
        Livewire::test(ListSafetyIncidents::class)->assertCanSeeTableRecords([$mine, $other]);
        Livewire::test(ViewSafetyIncident::class, ['record' => $mine->id])
            ->callAction('followUp', ['severity' => 'p3k', 'lost_days' => 0, 'root_cause' => 'Cutter tanpa pengaman', 'corrective_action' => 'Ganti cutter dengan pengaman otomatis'])
            ->assertHasNoActionErrors()
            ->callAction('close')
            ->assertHasNoActionErrors();
        $this->assertSame(IncidentStatus::Closed, $mine->fresh()->status);

        $this->actingAs($this->head->user);
        Livewire::test(ListSafetyIncidents::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_reporting_on_the_web_with_a_photo(): void
    {
        Storage::fake('local');
        $this->actingAs($this->operator->user);

        Livewire::test(ListSafetyIncidents::class)
            ->callAction('report', [
                'severity' => 'hampir_celaka',
                'occurred_at' => '2026-11-04 09:15',
                'location' => 'Tangga gudang',
                'description' => 'Anak tangga gudang lepas, hampir jatuh.',
                'photos' => [UploadedFile::fake()->image('tangga.jpg')],
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, SafetyIncident::query()->sole()->attachments()->count());
    }

    public function test_ppe_is_issued_replaced_reminded_and_shown_on_the_phone(): void
    {
        Notification::fake();
        $this->assertRefused(fn () => $this->service->issuePpe([$this->operator->id], 'Sepatu safety', '42', 1, CarbonImmutable::parse('2026-11-01'), null, null, $this->head->user));

        $this->actingAs($this->officer->user);
        Livewire::test(ListPpeIssuances::class)
            ->callAction('issue', ['department_ids' => [$this->operator->department_id], 'item' => 'Sepatu safety', 'size' => '42', 'quantity' => 1, 'issued_on' => '2025-11-10', 'replace_months' => 12])
            ->assertHasNoActionErrors();
        $this->assertSame(3, PpeIssuance::query()->count());
        $this->assertSame('2026-11-10', PpeIssuance::query()->where('employee_id', $this->operator->id)->sole()->replace_on->toDateString());

        Setting::put('safety.ppe_reminder_days', 7);
        $this->artisan('k3:ingatkan')->assertSuccessful();
        Notification::assertSentTo($this->officer->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_starts_with($notice->title, '3 APD'));

        $this->service->issuePpe([$this->operator->id], 'Sepatu safety', '43', 1, CarbonImmutable::parse('2026-11-04'), null, null, $this->officer->user);
        $this->assertNotNull(PpeIssuance::query()->where('employee_id', $this->operator->id)->where('size', '42')->sole()->replaced_at);
        $this->assertSame('2027-11-04', PpeIssuance::query()->where('employee_id', $this->operator->id)->where('size', '43')->sole()->replace_on->toDateString(), 'Masa ganti diambil dari daftar APD (12 bulan).');

        $this->operator->user->device()->create(['device_id' => 'hp-op']);
        $this->actingAs($this->operator->user, 'sanctum')->withHeader('X-Device-Id', 'hp-op')
            ->getJson('/api/v1/my/ppe')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.size', '43')
            ->assertJsonPath('data.0.is_due', false);

        $this->actingAs($this->operator->user, 'web');
        $this->get(route('filament.admin.resources.apd-karyawan.index'))->assertForbidden();
    }

    public function test_it_edits_officer_departments_and_ppe_list_and_the_feature_can_be_switched_off(): void
    {
        $it = User::factory()->create();
        $it->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($it);

        Livewire::test(GeneralSettings::class)
            ->set('data.safety_ppe_items', "Helm safety | 24\nApron kimia | 6")
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(['Helm safety' => 24, 'Apron kimia' => 6], Setting::get('safety.ppe_items'));

        Livewire::test(GeneralSettings::class)
            ->set('data.safety_ppe_items', 'Apron tanpa bulan')
            ->call('save')
            ->assertHasErrors();

        FeatureSwitch::save(array_values(array_diff(array_keys(MenuAccess::FEATURES), ['safety'])));
        $this->assertFalse(MenuAccess::allows($this->hrd, 'safety'));
        $this->operator->user->device()->create(['device_id' => 'hp-op']);
        $this->actingAs($this->operator->user, 'sanctum')->withHeader('X-Device-Id', 'hp-op')->getJson('/api/v1/safety/incidents')->assertForbidden();
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
            $this->fail('Seharusnya ditolak.');
        } catch (BusinessRuleException) {
            $this->addToAssertionCount(1);
        }
    }

    private function employee(PositionLevel $level, Department $department, ?Employee $supervisor = null): Employee
    {
        return Employee::factory()->create([
            'user_id' => User::factory(),
            'department_id' => $department->id,
            'position_id' => Position::factory()->level($level),
            'supervisor_id' => $supervisor?->id,
        ]);
    }
}
