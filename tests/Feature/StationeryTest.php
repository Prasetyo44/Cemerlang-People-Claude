<?php

namespace Tests\Feature;

use App\Enums\StationeryRequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\StationeryItems\Pages\ManageStationeryItems;
use App\Filament\Resources\StationeryRequests\Pages\ListStationeryRequests;
use App\Filament\Resources\StationeryRequests\Pages\ViewStationeryRequest;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\StationeryItem;
use App\Models\StationeryRequest;
use App\Models\User;
use App\Notifications\ActivityNotice;
use App\Services\StationeryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class StationeryTest extends TestCase
{
    use RefreshDatabase;

    private StationeryService $service;

    private User $hrd;

    private Employee $staff;

    private StationeryItem $pen;

    private StationeryItem $paper;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-02 09:00:00');
        $this->seed(RoleSeeder::class);
        $this->service = app(StationeryService::class);

        $branch = Branch::factory()->create();
        $this->hrd = User::factory()->create();
        $this->hrd->assignRole(User::ROLE_HRD);
        Employee::factory()->create(['user_id' => $this->hrd->id, 'branch_id' => $branch->id]);
        $this->staff = Employee::factory()->create(['user_id' => User::factory(), 'branch_id' => $branch->id]);

        $this->pen = $this->service->createItem(['code' => 'ATK-01', 'name' => 'Pulpen hitam', 'unit' => 'pcs', 'branch_id' => $branch->id, 'minimum_stock' => 5], 20, $this->hrd);
        $this->paper = $this->service->createItem(['code' => 'ATK-02', 'name' => 'Kertas A4', 'unit' => 'rim', 'branch_id' => $branch->id], 3, $this->hrd);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_stock_is_reserved_on_submit_and_the_shortfall_returns_on_issue(): void
    {
        Notification::fake();
        $request = $this->submit([[$this->pen, 10], [$this->paper, 2]]);
        Notification::assertSentTo($this->hrd, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Bon ATK {$request->code} mohon disiapkan");

        $this->assertSame('2026-11-04', $request->service_date->toDateString(), 'Jadwal layanan hari Rabu berikutnya.');
        $this->assertSame(10, $this->pen->refresh()->stock);
        $this->assertSame(1, $this->paper->refresh()->stock);

        $this->service->prepare($request, $this->hrd);
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->title === "Bon ATK {$request->code} sudah disiapkan");

        try {
            $this->issue($request, [10, 1]);
            $this->fail('Belum hari Rabu.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('Rabu', $exception->getMessage());
        }

        CarbonImmutable::setTestNow('2026-11-04 10:00:00');

        try {
            $this->issue($request, [10, 1]);
            $this->fail('Kurang dari permintaan wajib beralasan.');
        } catch (BusinessRuleException $exception) {
            $this->assertStringContainsString('alasan', $exception->getMessage());
        }

        $this->issue($request, [10, 1], 'Kertas tinggal sedikit');

        $this->assertSame(StationeryRequestStatus::Issued, $request->refresh()->status);
        $this->assertSame(2, $this->paper->refresh()->stock, 'Sisa 1 rim yang tidak diserahkan kembali ke stok.');
        $this->assertSame(['Stok awal', 'Dipesan bon '.$request->code, 'Sisa bon '.$request->code.' dikembalikan'], $this->paper->movements()->orderBy('id')->pluck('reason')->all());
    }

    public function test_rejecting_or_cancelling_returns_everything_and_stock_cannot_go_negative(): void
    {
        $first = $this->submit([[$this->pen, 15]]);
        $this->service->cancel($first, $this->staff->user);
        $this->assertSame(20, $this->pen->refresh()->stock);

        $second = $this->submit([[$this->pen, 15]]);
        Notification::fake();
        $this->service->reject($second, $this->hrd, 'Stok untuk kebutuhan kantor pusat');
        Notification::assertSentTo($this->staff->user, ActivityNotice::class, fn (ActivityNotice $notice): bool => $notice->status === 'danger' && $notice->body === 'Stok untuk kebutuhan kantor pusat');
        $this->assertSame(20, $this->pen->refresh()->stock);

        $this->expectExceptionMessage('Stok Kertas A4 tidak cukup');
        $this->submit([[$this->pen, 1], [$this->paper, 4]]);
    }

    public function test_only_the_requester_cancels_and_only_hrd_processes(): void
    {
        $request = $this->submit([[$this->pen, 1]]);

        $this->assertFalse($this->service->canCancel($request, $this->hrd));
        $this->expectException(BusinessRuleException::class);
        $this->service->prepare($request, $this->staff->user);
    }

    public function test_stock_adjustment_needs_a_reason_and_is_logged(): void
    {
        $this->service->adjust($this->pen, -4, 'Rusak tinta bocor', $this->hrd);

        $this->assertSame(16, $this->pen->refresh()->stock);
        $this->assertSame(-4, $this->pen->movements()->latest('id')->value('delta'));

        $this->expectException(BusinessRuleException::class);
        $this->service->adjust($this->pen, 5, 'ok', $this->hrd);
    }

    public function test_employee_submits_and_hrd_prepares_from_the_panel(): void
    {
        $this->actingAs($this->staff->user);

        Livewire::test(ListStationeryRequests::class)
            ->callAction('submit', data: [
                'purpose' => 'Administrasi gudang',
                'lines' => [['stationery_item_id' => $this->pen->id, 'quantity' => 3]],
            ])
            ->assertHasNoActionErrors();

        $request = StationeryRequest::query()->sole();
        $this->assertSame(17, $this->pen->refresh()->stock);

        $this->actingAs($this->hrd);
        Livewire::test(ViewStationeryRequest::class, ['record' => $request->getRouteKey()])
            ->callAction('prepare')
            ->assertActionVisible('issue')
            ->assertActionDisabled('issue');

        $this->assertSame(StationeryRequestStatus::Prepared, $request->refresh()->status);

        Livewire::test(ManageStationeryItems::class)
            ->callTableAction('adjust', $this->pen, data: ['delta' => 10, 'reason' => 'Pembelian November'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(27, $this->pen->refresh()->stock);
    }

    /**
     * @param  list<array{0: StationeryItem, 1: int}>  $lines
     */
    private function submit(array $lines): StationeryRequest
    {
        return $this->service->submit($this->staff, 'Kebutuhan kantor', array_map(fn (array $line): array => ['stationery_item_id' => $line[0]->id, 'quantity' => $line[1]], $lines), $this->staff->user);
    }

    /**
     * @param  list<int>  $quantities
     */
    private function issue(StationeryRequest $request, array $quantities, ?string $note = null): void
    {
        $issued = $request->lines()->orderBy('id')->pluck('id')->combine($quantities)->all();

        $this->service->issue($request->refresh(), $this->hrd, 'Budi', $issued, $note);
    }
}
