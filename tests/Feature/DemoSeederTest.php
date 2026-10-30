<?php

namespace Tests\Feature;

use App\Enums\CandidateStage;
use App\Enums\PerformanceReviewStatus;
use App\Enums\PurchaseStatus;
use App\Enums\RepairTicketStatus;
use App\Models\Announcement;
use App\Models\Candidate;
use App\Models\CollectiveLeave;
use App\Models\InventoryLoan;
use App\Models\OvertimeRequest;
use App\Models\PerformanceReview;
use App\Models\PurchaseRequest;
use App\Models\RepairTicket;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->assertTrue(OvertimeRequest::query()->sole()->work_date->isMonday());
        $this->assertSame(2, Announcement::query()->count());
        $this->assertSame(['2026-12-24'], CollectiveLeave::query()->sole()->dates);
        $this->assertSame(2, InventoryLoan::query()->count());
        $this->assertSame([RepairTicketStatus::New, RepairTicketStatus::InProgress, RepairTicketStatus::AwaitingVerification], RepairTicket::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([PurchaseStatus::AwaitingSupervisor, PurchaseStatus::Processing], PurchaseRequest::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([PerformanceReviewStatus::Published, PerformanceReviewStatus::Draft], PerformanceReview::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([CandidateStage::Applied, CandidateStage::Interview, CandidateStage::Hired, CandidateStage::Rejected], Candidate::query()->orderBy('id')->pluck('stage')->all());
    }
}
