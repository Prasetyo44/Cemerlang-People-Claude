<?php

namespace Tests\Feature;

use App\Enums\GuestVisitSource;
use App\Enums\GuestVisitStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\GuestVisits\Pages\ListGuestVisits;
use App\Filament\Resources\GuestVisits\Pages\ViewGuestVisit;
use App\Models\Employee;
use App\Models\GuestVisit;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\GuestVisitService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class GuestVisitTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-04 09:00:00');
        Notification::fake();
        $this->seed(RoleSeeder::class);
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        $this->it = User::factory()->create();
        $this->it->assignRole(User::ROLE_SUPER_ADMIN);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_a_customer_fills_the_public_form_without_login_and_hrd_and_it_are_notified(): void
    {
        $this->get('/form/kunjungan-customer')->assertOk()->assertSee('Form Kunjungan Customer')->assertSee('Plat kendaraan');

        $this->post('/form/kunjungan-customer', $this->formData())
            ->assertRedirect('/form/kunjungan-customer')
            ->assertSessionHas('guest_visit_code', 'TMU/20261104/001');

        $visit = GuestVisit::query()->sole();
        $this->assertSame(GuestVisitSource::WebForm, $visit->source);
        $this->assertSame(GuestVisitStatus::Scheduled, $visit->status);
        $this->assertSame('2026-11-05 10:30', $visit->planned_at->format('Y-m-d H:i'));
        $this->assertSame('B 1234 XYZ', $visit->vehicle_plate);
        Notification::assertSentTo([$this->hrd, $this->it], ActivityNotice::class);

        $this->followingRedirects()->post('/form/kunjungan-customer', $this->formData())->assertSee('Data kunjungan terkirim');
    }

    public function test_the_public_form_rejects_bad_input_spam_and_a_closed_form(): void
    {
        $this->post('/form/kunjungan-customer', $this->formData(['phone' => 'abc', 'purpose' => '']))
            ->assertSessionHasErrors(['phone', 'purpose']);

        $this->post('/form/kunjungan-customer', $this->formData(['visit_date' => '2026-11-01']))
            ->assertSessionHasErrors('form');

        $this->post('/form/kunjungan-customer', $this->formData(['website' => 'http://spam.example']))
            ->assertSessionHas('guest_visit_code', 'TERKIRIM');
        $this->assertSame(0, GuestVisit::query()->count());
        $this->flushSession();

        app(GuestVisitService::class)->saveFormSettings(['is_open' => false, 'title' => 'Kunjungan Tamu', 'intro' => '', 'success_message' => 'Terima kasih', 'ask_email' => false, 'ask_vehicle' => false], $this->hrd);
        $this->get('/form/kunjungan-customer')->assertOk()->assertSee('Kunjungan Tamu')->assertSee('sedang ditutup')->assertDontSee('Plat kendaraan');
        $this->post('/form/kunjungan-customer', $this->formData())->assertSessionHasErrors('form');

        $employee = Employee::factory()->create(['user_id' => User::factory()]);
        $this->expectException(BusinessRuleException::class);
        app(GuestVisitService::class)->saveFormSettings(['is_open' => true], $employee->user);
    }

    public function test_only_hrd_and_it_open_and_edit_customer_visits(): void
    {
        $visit = GuestVisit::factory()->create();

        $employee = Employee::factory()->create(['user_id' => User::factory()]);
        $this->actingAs($employee->user)->get('/customer-visit')->assertForbidden();
        $this->actingAs($employee->user)->get('/customer-visit/'.$visit->id)->assertForbidden();

        $this->actingAs($this->it)->get('/customer-visit')->assertOk()->assertSee($visit->company_name);

        $this->actingAs($this->hrd);
        Livewire::test(ListGuestVisits::class)
            ->assertCanSeeTableRecords([$visit])
            ->callAction('create', data: [
                'visitor_name' => 'Budi Hartono', 'company_name' => 'PT Maju Printing', 'phone' => '0812 3333 4444', 'visitor_count' => 3,
                'host_name' => 'Pak Andi', 'host_employee_id' => $employee->id, 'visit_date' => '2026-11-06', 'visit_time' => '14:00', 'purpose' => 'Negosiasi harga tinta',
            ])
            ->assertHasNoActionErrors()
            ->callAction('formSettings', data: ['is_open' => true, 'title' => 'Form Tamu PT', 'intro' => 'Halo', 'success_message' => 'Terima kasih', 'ask_email' => true, 'ask_vehicle' => false])
            ->assertHasNoActionErrors();

        $internal = GuestVisit::query()->where('source', GuestVisitSource::Internal)->sole();
        $this->assertSame($this->hrd->id, $internal->created_by_user_id);
        $this->assertSame('Form Tamu PT', GuestVisitService::formSettings()['title']);

        Livewire::test(ViewGuestVisit::class, ['record' => $visit->getRouteKey()])
            ->callAction('edit', data: ['visitor_name' => 'Nama Diperbaiki', 'visit_date' => '2026-11-05', 'visit_time' => '11:00', 'internal_note' => 'Siapkan ruang meeting'])
            ->assertHasNoActionErrors()
            ->callAction('status_datang')
            ->assertHasNoActionErrors()
            ->callAction('status_selesai')
            ->assertHasNoActionErrors();

        $visit->refresh();
        $this->assertSame('Nama Diperbaiki', $visit->visitor_name);
        $this->assertSame('Siapkan ruang meeting', $visit->internal_note);
        $this->assertSame(GuestVisitStatus::Finished, $visit->status);
        $this->assertNotNull($visit->arrived_at);
        $this->assertNotNull($visit->left_at);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function formData(array $override = []): array
    {
        return [
            'visitor_name' => 'Linda Wijaya',
            'company_name' => 'PT Kemasan Prima',
            'phone' => '0812-9988-7766',
            'email' => 'linda@example.com',
            'visitor_count' => 2,
            'host_name' => 'Bagian Purchasing',
            'visit_date' => '2026-11-05',
            'visit_time' => '10:30',
            'purpose' => 'Presentasi produk kemasan',
            'vehicle_plate' => 'b 1234 xyz',
            ...$override,
        ];
    }
}
