<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Enums\EmploymentType;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Filament\Resources\Employees\RelationManagers\DocumentsRelationManager;
use App\Filament\Widgets\ExpiringContractsWidget;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EmployeeDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-02 08:00:00');
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_hrd_uploads_a_document_and_only_hrd_or_the_owner_can_open_it(): void
    {
        $owner = Employee::factory()->create(['user_id' => User::factory()]);
        $colleague = Employee::factory()->create(['user_id' => User::factory()]);

        Livewire::actingAs($this->hrd)
            ->test(DocumentsRelationManager::class, ['ownerRecord' => $owner, 'pageClass' => ViewEmployee::class])
            ->callAction(TestAction::make(CreateAction::class)->table(), [
                'type' => DocumentType::Npwp->value,
                'number' => '12.345.678.9-012.000',
                'path' => UploadedFile::fake()->create('npwp.pdf', 100, 'application/pdf'),
            ])
            ->assertHasNoActionErrors();

        $document = EmployeeDocument::query()->sole();
        $this->assertSame(DocumentType::Npwp, $document->type);
        $this->assertSame('npwp.pdf', $document->original_name);
        $this->assertSame($this->hrd->id, $document->uploaded_by_user_id);
        Storage::disk('local')->assertExists($document->path);

        $this->actingAs($this->hrd)->get(route('employee-documents.show', $document))->assertOk();
        $this->actingAs($owner->user)->get(route('employee-documents.show', $document))->assertOk();
        $this->actingAs($colleague->user)->get(route('employee-documents.show', $document))->assertForbidden();
    }

    public function test_documents_tab_is_hidden_from_supervisors(): void
    {
        $supervisor = User::factory()->create();
        $supervisor->assignRole(User::ROLE_EMPLOYEE);

        $this->actingAs($supervisor);
        $this->assertFalse(DocumentsRelationManager::canViewForRecord(Employee::factory()->create(), ViewEmployee::class));

        $this->actingAs($this->hrd);
        $this->assertTrue(DocumentsRelationManager::canViewForRecord(Employee::factory()->create(), ViewEmployee::class));
    }

    public function test_deleting_a_document_removes_its_file(): void
    {
        Storage::disk('local')->put('dokumen-karyawan/ktp.pdf', 'isi');
        $document = EmployeeDocument::factory()->create(['path' => 'dokumen-karyawan/ktp.pdf']);

        $document->delete();

        Storage::disk('local')->assertMissing('dokumen-karyawan/ktp.pdf');
    }

    public function test_hrd_and_supervisor_are_reminded_30_and_7_days_before_a_contract_ends(): void
    {
        Notification::fake();
        $supervisor = Employee::factory()->create(['user_id' => User::factory()]);
        $contract = Employee::factory()->create([
            'employment_type' => EmploymentType::Contract,
            'contract_end_date' => '2026-12-02',
            'supervisor_id' => $supervisor->id,
        ]);
        Employee::factory()->create(['employment_type' => EmploymentType::Contract, 'contract_end_date' => '2026-12-20']);

        $this->artisan('kontrak:ingatkan')->assertSuccessful();

        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Kontrak {$contract->name} habis 30 hari lagi");
        Notification::assertSentTo($supervisor->user, ActivityNotice::class);
        Notification::assertSentToTimes($this->hrd, ActivityNotice::class, 1);

        CarbonImmutable::setTestNow('2026-11-25 08:00:00');
        $this->artisan('kontrak:ingatkan')->assertSuccessful();

        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Kontrak {$contract->name} habis 7 hari lagi" && $notice->status === 'danger');
    }

    public function test_probation_and_expiring_documents_are_reminded(): void
    {
        Notification::fake();
        $newHire = Employee::factory()->create(['probation_end_date' => '2026-11-09']);
        $driver = Employee::factory()->create();
        EmployeeDocument::factory()->create(['employee_id' => $driver->id, 'type' => DocumentType::DrivingLicense, 'expires_on' => '2026-12-02']);

        $this->artisan('kontrak:ingatkan')->expectsOutputToContain('2 pengingat')->assertSuccessful();

        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => str_contains($notice->title, "Masa percobaan {$newHire->name}"));
        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "SIM {$driver->name} habis 30 hari lagi");
    }

    public function test_dashboard_lists_contracts_ending_soon_for_hrd(): void
    {
        $soon = Employee::factory()->create(['employment_type' => EmploymentType::Contract, 'contract_end_date' => '2026-11-20']);
        $later = Employee::factory()->create(['employment_type' => EmploymentType::Contract, 'contract_end_date' => '2027-06-01']);

        Livewire::actingAs($this->hrd)->test(ExpiringContractsWidget::class)
            ->assertCanSeeTableRecords([$soon])
            ->assertCanNotSeeTableRecords([$later])
            ->assertSee('18 hari');
    }

    public function test_contract_end_date_is_required_for_contract_employees(): void
    {
        $this->actingAs($this->hrd);

        Livewire::test(CreateEmployee::class)
            ->fillForm(['employment_type' => EmploymentType::Contract->value])
            ->call('create')
            ->assertHasFormErrors(['contract_end_date' => 'required']);
    }
}
