<?php

namespace App\Http\Resources;

use App\Enums\ContractStatus;
use App\Enums\EvaluationStatus;
use App\Enums\PositionLevel;
use App\Enums\Review360Status;
use App\Enums\TechnicianReportForm;
use App\Http\Controllers\Api\V1\ManagerOverviewController;
use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use App\Models\EmploymentContract;
use App\Models\Review360Rater;
use App\Models\TechnicianReport;
use App\Services\FeatureSwitch;
use App\Services\MenuAccess;
use App\Services\OvertimeService;
use App\Services\ProfilePhotoService;
use App\Services\PurchaseService;
use App\Services\RepairTicketService;
use App\Services\ShiftRoster;
use App\Services\SurveyService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $balance = $this->leaveBalances->firstWhere('year', now()->year);

        return [
            'id' => $this->id,
            'nik' => $this->nik,
            'name' => $this->name,
            'email' => $this->email,
            'photo_version' => ProfilePhotoService::version($this->resource),
            'branch' => $this->branch?->name,
            'department' => $this->department?->name,
            'position' => $this->position?->name,
            'supervisor' => $this->supervisor?->name,
            'attendance_mode' => $this->attendance_mode->value,
            'attendance_mode_label' => $this->attendance_mode->getLabel(),
            'shift' => $this->todayShift(),
            'biodata_status' => $this->biodataStatus()->value,
            'biodata_status_label' => $this->biodataStatus()->getLabel(),
            'contracts_to_sign' => EmploymentContract::query()->where('employee_id', $this->id)->where('status', ContractStatus::AwaitingEmployee)->count(),
            'review360_to_fill' => Review360Rater::query()->where('rater_employee_id', $this->id)->whereNull('submitted_at')
                ->whereHas('participant.cycle', fn ($query) => $query->where('status', Review360Status::Open))->count(),
            'evaluations_to_fill' => EmployeeEvaluation::query()->where('evaluator_id', $this->id)->where('status', EvaluationStatus::AwaitingSupervisor)->count(),
            'surveys_to_fill' => FeatureSwitch::isEnabled('surveys') ? app(SurveyService::class)->openFor($this->resource)->count() : 0,
            'is_evaluator' => EmployeeEvaluation::query()->where('evaluator_id', $this->id)->exists(),
            'registration_pending' => $this->user?->awaitsRegistrationApproval() ?? false,
            'can_submit_overtime' => $this->user?->isHrd() || OvertimeService::employeeCanSubmit($this->resource),
            'can_view_team' => $this->user !== null && ManagerOverviewController::canSeeTeam($this->user),
            'can_view_sales' => $this->user !== null && ManagerOverviewController::canSeeSales($this->user),
            'can_use_purchases' => $this->user !== null && (PurchaseService::canSubmit($this->user) || $this->positionLevel()->value >= PositionLevel::Kepala->value),
            'can_use_repairs' => $this->user !== null && (RepairTicketService::canSubmit($this->user) || RepairTicketService::isHandler($this->user)),
            'can_use_technician_reports' => $this->user !== null && $this->user->can('create', TechnicianReport::class)
                && ($this->user->isHrd() || TechnicianReportForm::isTechnicalEmployee($this->resource)),
            // Menu yang boleh tampil di HP: gabungan Fitur Aktif (Tim IT) dan Menu per Peran, sama seperti di website.
            'features' => MenuAccess::featureMapFor($this->user),
            'leave_balance' => $balance === null ? null : [
                'year' => $balance->year,
                'remaining_days' => $balance->remainingDays(),
                'used_days' => $balance->used_days,
            ],
        ];
    }

    /**
     * Shift hari ini (jadwal shift bergilir bila ada, selain itu shift tetap).
     *
     * @return array{name: string, start_time: string, end_time: string}|null
     */
    private function todayShift(): ?array
    {
        $today = CarbonImmutable::today();
        $schedule = app(ShiftRoster::class)->scheduleOn($this->resource, $today);

        if ($schedule?->is_day_off) {
            return ['name' => 'Libur hari ini', 'start_time' => '-', 'end_time' => '-'];
        }

        $shift = $this->resource->shiftOn($today);

        return $shift === null ? null : [
            'name' => $shift->name,
            'start_time' => substr($shift->start_time, 0, 5),
            'end_time' => substr($shift->end_time, 0, 5),
        ];
    }
}
