<?php

namespace Tests\Feature;

use App\Enums\HrLetterType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\HrLetters\Pages\ManageHrLetters;
use App\Models\Employee;
use App\Models\HrLetter;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\HrLetterService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class HrLetterTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private HrLetterService $letters;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-02 09:00:00');
        $this->seed(RoleSeeder::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->letters = app(HrLetterService::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_warning_letters_are_numbered_valid_six_months_and_must_escalate(): void
    {
        Notification::fake();
        $employee = Employee::factory()->create(['user_id' => User::factory()]);

        $sp1 = $this->letters->issue($this->warning($employee, HrLetterType::Warning1), $this->hrd);

        $this->assertSame('001/SP1/HRD/XI/2026', $sp1->number);
        $this->assertSame('2027-05-01', $sp1->valid_until->toDateString());
        Notification::assertSentTo($employee->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === 'Anda menerima SP 1');

        $this->assertBusinessRule('masih punya SP 1 aktif', fn () => $this->letters->issue($this->warning($employee, HrLetterType::Warning1), $this->hrd));
        $this->assertSame(HrLetterType::Warning2, $this->letters->suggestedWarning($employee));

        $sp2 = $this->letters->issue($this->warning($employee, HrLetterType::Warning2), $this->hrd);
        $this->assertSame('001/SP2/HRD/XI/2026', $sp2->number);

        CarbonImmutable::setTestNow('2027-06-01 09:00:00');
        $this->assertSame(HrLetterType::Warning1, $this->letters->suggestedWarning($employee), 'Setelah 6 bulan SP tidak berlaku lagi.');
    }

    public function test_certificate_is_for_active_staff_and_paklaring_for_those_who_left(): void
    {
        $active = Employee::factory()->create();
        $resigned = Employee::factory()->create(['resign_date' => '2026-10-31', 'is_active' => false]);

        $this->assertBusinessRule('Isi dulu tanggal keluar', fn () => $this->letters->issue(['type' => 'paklaring', 'employee_id' => $active->id, 'issued_on' => '2026-11-02', 'subject' => 'Berkinerja baik'], $this->hrd));
        $this->assertBusinessRule('gunakan paklaring', fn () => $this->letters->issue(['type' => 'keterangan_kerja', 'employee_id' => $resigned->id, 'issued_on' => '2026-11-02', 'subject' => 'Pengajuan KPR'], $this->hrd));

        $employee = User::factory()->create();
        $employee->assignRole(User::ROLE_EMPLOYEE);
        $this->assertBusinessRule('diterbitkan oleh HRD', fn () => $this->letters->issue(['type' => 'keterangan_kerja', 'employee_id' => $active->id, 'issued_on' => '2026-11-02', 'subject' => 'Pengajuan KPR'], $employee));

        $paklaring = $this->letters->issue(['type' => 'paklaring', 'employee_id' => $resigned->id, 'issued_on' => '2026-11-02', 'subject' => 'Selama bekerja menunjukkan dedikasi yang baik.'], $this->hrd);
        $this->assertSame('001/PKL/HRD/XI/2026', $paklaring->number);
        $this->assertNull($paklaring->valid_until);
    }

    public function test_letter_prints_with_letterhead_for_hrd_and_owner_only(): void
    {
        Setting::put('company.address', 'Jl. Contoh No. 1, Tangerang');
        $owner = Employee::factory()->create(['user_id' => User::factory(), 'join_date' => '2020-03-01']);
        $colleague = Employee::factory()->create(['user_id' => User::factory()]);
        $letter = $this->letters->issue(['type' => 'keterangan_kerja', 'employee_id' => $owner->id, 'issued_on' => '2026-11-02', 'subject' => 'pengajuan KPR di Bank BCA'], $this->hrd);

        $this->actingAs($this->hrd)->get(route('hr-letters.print', $letter))->assertOk()
            ->assertSee('PT Warnatama Cemerlang')
            ->assertSee('Jl. Contoh No. 1, Tangerang')
            ->assertSee('Nomor: 001/SKK/HRD/XI/2026')
            ->assertSee('1 Maret 2020')
            ->assertSee('pengajuan KPR di Bank BCA');
        $this->actingAs($owner->user)->get(route('hr-letters.print', $letter))->assertOk();
        $this->actingAs($colleague->user)->get(route('hr-letters.print', $letter))->assertForbidden();
    }

    public function test_hrd_issues_and_voids_from_the_web_and_employee_sees_only_own(): void
    {
        $employee = Employee::factory()->create(['user_id' => User::factory()]);
        $employee->user->assignRole(User::ROLE_EMPLOYEE);
        $other = HrLetter::factory()->create();

        Livewire::actingAs($this->hrd)->test(ManageHrLetters::class)
            ->callAction('issue', data: ['type' => 'sp1', 'employee_id' => $employee->id, 'issued_on' => '2026-11-02', 'subject' => 'Terlambat 6 kali dalam sebulan', 'reference' => 'PP Pasal 12'])
            ->assertHasNoActionErrors()
            ->callAction('letterhead', data: ['name' => 'PT Warnatama Cemerlang', 'address' => 'Jl. Industri 5', 'city' => 'Tangerang'])
            ->assertHasNoActionErrors();

        $letter = HrLetter::query()->where('employee_id', $employee->id)->sole();
        $this->assertSame(HrLetterType::Warning1, $letter->type);
        $this->assertSame('Jl. Industri 5', Setting::get('company.address'));

        Livewire::actingAs($employee->user)->test(ManageHrLetters::class)
            ->assertCanSeeTableRecords([$letter])
            ->assertCanNotSeeTableRecords([$other])
            ->assertActionHidden('issue');

        Livewire::actingAs($this->hrd)->test(ManageHrLetters::class)
            ->callTableAction('void', $letter, data: ['reason' => 'Salah orang'])
            ->assertHasNoTableActionErrors();
        $this->assertNotNull($letter->refresh()->voided_at);
        $this->assertSame(HrLetterType::Warning1, $this->letters->suggestedWarning($employee), 'SP yang dibatalkan tidak dihitung.');
    }

    /**
     * @return array{type: HrLetterType, employee_id: int, issued_on: string, subject: string}
     */
    private function warning(Employee $employee, HrLetterType $type): array
    {
        return ['type' => $type, 'employee_id' => $employee->id, 'issued_on' => '2026-11-02', 'subject' => 'Tidak masuk 3 hari tanpa keterangan'];
    }

    private function assertBusinessRule(string $message, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Seharusnya ditolak: {$message}");
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
