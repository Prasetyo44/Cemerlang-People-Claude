<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Enums\ContractStatus;
use App\Enums\ExitStatus;
use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Enums\PerformanceReviewStatus;
use App\Enums\PurchaseStatus;
use App\Enums\RepairTicketStatus;
use App\Enums\RequestStatus;
use App\Enums\Review360Status;
use App\Models\Announcement;
use App\Models\Candidate;
use App\Models\CollectiveLeave;
use App\Models\Employee;
use App\Models\EmployeeExit;
use App\Models\EmploymentContract;
use App\Models\InventoryLoan;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\PerformanceReview;
use App\Models\PeriodLock;
use App\Models\PurchaseRequest;
use App\Models\Reimbursement;
use App\Models\RepairTicket;
use App\Models\Review360Cycle;
use App\Models\Review360Rater;
use App\Models\SecurityAttendance;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Codespaces mengisi data contoh kapan saja, termasuk Jumat malam saat besoknya libur.
     */
    public function test_demo_data_can_be_seeded_on_a_friday_evening(): void
    {
        $this->travelTo('2026-10-30 21:50:00');

        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);

        $this->assertTrue(OvertimeRequest::query()->where('status', RequestStatus::Pending)->sole()->work_date->isMonday());
        $this->assertSame(2, Announcement::query()->count());
        $this->assertSame(['2026-12-24'], CollectiveLeave::query()->sole()->dates);
        $this->assertSame(2, InventoryLoan::query()->count());
        $this->assertSame([RepairTicketStatus::New, RepairTicketStatus::InProgress, RepairTicketStatus::AwaitingVerification], RepairTicket::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([PurchaseStatus::AwaitingSupervisor, PurchaseStatus::Processing], PurchaseRequest::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([PerformanceReviewStatus::Published, PerformanceReviewStatus::Draft], PerformanceReview::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([Review360Status::Published, Review360Status::Open], Review360Cycle::query()->orderBy('id')->pluck('status')->all());
        $this->assertNotNull(Review360Cycle::query()->first()->participants()->sole()->score, 'Hasil 360 semester lalu sudah dihitung.');
        $this->assertSame(1, Review360Rater::query()->where('rater_employee_id', Employee::query()->where('nik', 'DEMO005')->value('id'))->whereNull('submitted_at')->count(), 'Joko masih punya tugas menilai Rina.');
        $this->assertSame([ContractStatus::Signed, ContractStatus::AwaitingEmployee, ContractStatus::AwaitingCompany], EmploymentContract::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([ExitStatus::Processing, ExitStatus::Submitted], EmployeeExit::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([CandidateStage::Applied, CandidateStage::Interview, CandidateStage::Test, CandidateStage::Hired, CandidateStage::Rejected], Candidate::query()->orderBy('id')->pluck('stage')->all());
        $this->assertSame(6, SecurityAttendance::query()->whereRelation('securityGuard', 'guard_code', 'GAS-0145')->whereNotNull('check_out_at')->count(), 'Jaga malam dari scan mesin tercatat utuh.');
        $this->assertSame(1, SecurityAttendance::query()->where('late_minutes', 22)->count());
        $draft = PayrollRun::query()->where('frequency', PayFrequency::Monthly)->where('status', PayrollStatus::Draft)->sole();
        $this->assertSame(120_000, $draft->lines()->whereRelation('employee', 'nik', 'DEMO005')->sole()->adjustment_addition, 'Gaji susulan masuk draft gaji bulan lalu.');
        $this->assertTrue(PeriodLock::query()->sole()->is_closed);

        $joko = $draft->lines()->whereRelation('employee', 'nik', 'DEMO005')->sole();
        $this->assertSame(11.0, $joko->overtime_hours, 'Contoh lembur bulan lalu: 3 jam hari kerja + hari Minggu (5 jam dipotong istirahat 1 jam) ×2.');
        $this->assertSame(30_000, $joko->meal_allowance, 'Uang makan Rp15.000 untuk tiap lembur minimal 3 jam.');

        $paid = PayrollRun::query()->where('status', PayrollStatus::Paid)->orderBy('frequency')->get();
        $this->assertSame(['2026-08-01', '2026-10-15'], $paid->map(fn (PayrollRun $run): string => $run->period_start->toDateString())->all(), 'Contoh gaji bulanan dan upah HL yang sudah ditransfer.');
        $this->assertSame([RequestStatus::Pending, RequestStatus::Approved], Reimbursement::query()->orderBy('id')->pluck('status')->all());

        $week = PayrollRun::query()->where('frequency', PayFrequency::Weekly)->where('status', PayrollStatus::Draft)->sole();
        $this->assertSame(['2026-10-22', '2026-10-28', '2026-10-31'], [$week->period_start->toDateString(), $week->period_end->toDateString(), $week->pay_date->toDateString()]);
        $ujang = $week->lines()->whereRelation('employee', 'nik', 'DEMO017')->sole();
        $this->assertStringContainsString('Sakit dengan surat dokter 1 hari dibayar', (string) $ujang->calculation_note);
        $this->assertSame(75_000, $ujang->overtime_pay + $ujang->meal_allowance, 'Lembur HL 3 jam × Rp20.000 + uang makan Rp15.000.');
        $this->assertStringContainsString('dibayar keputusan HRD', (string) $week->lines()->whereRelation('employee', 'nik', 'DEMO018')->sole()->calculation_note);
        $this->assertStringContainsString('menunggu keputusan HRD', (string) $week->lines()->whereRelation('employee', 'nik', 'DEMO019')->sole()->calculation_note);
    }

    /**
     * Sabtu dan Minggu bukan hari kerja; data contoh tetap harus bisa diisi ulang di hari itu.
     */
    #[DataProvider('weekendMoments')]
    public function test_demo_data_can_be_seeded_on_a_weekend(string $moment): void
    {
        $this->travelTo($moment);

        $this->seed([DatabaseSeeder::class, DemoSeeder::class]);

        $this->assertTrue(PayrollRun::query()->where('frequency', PayFrequency::Weekly)->exists());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function weekendMoments(): array
    {
        return ['Sabtu siang' => ['2026-11-07 12:30:00'], 'Minggu pagi' => ['2026-11-08 09:00:00']];
    }
}
