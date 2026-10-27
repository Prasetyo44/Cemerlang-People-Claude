<?php

namespace App\Services;

use App\Enums\ApprovalStepStatus;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\LeaveCategory;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\ApprovalStep;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\ApprovalNeeded;
use App\Notifications\RequestDecided;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Siklus hidup pengajuan: ajukan, setujui/tolak per tahap, batalkan, lalu terapkan efeknya ke absensi dan saldo cuti.
 */
class EmployeeRequestService
{
    public function __construct(
        private ApprovalRouter $router,
        private WorkCalendar $calendar,
        private AttendanceProcessor $processor,
    ) {}

    /**
     * Mengajukan cuti, izin, sakit, atau dinas luar.
     *
     * @param  list<UploadedFile>  $files
     */
    public function submitAbsence(Employee $employee, LeaveType $leaveType, CarbonImmutable $start, CarbonImmutable $end, string $reason, User $actor, array $files = []): EmployeeRequest
    {
        if (! $leaveType->is_active) {
            throw new BusinessRuleException('Jenis pengajuan ini sudah tidak aktif.');
        }

        if ($end->lessThan($start)) {
            throw new BusinessRuleException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        if ($leaveType->requires_attachment && $files === []) {
            throw new BusinessRuleException("{$leaveType->name} wajib melampirkan foto bukti (misal Surat Keterangan Dokter).");
        }

        $days = count($this->calendar->workDays($employee, $start, $end));

        if ($days === 0) {
            throw new BusinessRuleException('Rentang tanggal tidak berisi hari kerja.');
        }

        if ($leaveType->max_days !== null && $days > $leaveType->max_days) {
            throw new BusinessRuleException("{$leaveType->name} maksimal {$leaveType->max_days} hari kerja per pengajuan.");
        }

        $this->ensureNoOverlap($employee, $start, $end);

        if ($leaveType->deducts_balance) {
            $this->ensureBalance($employee, $start, $end, $days);
        }

        return $this->create($employee, $leaveType->category->requestKind(), $actor, [
            'leave_type_id' => $leaveType->id,
            'start_date' => $start,
            'end_date' => $end,
            'days' => $days,
            'reason' => $reason,
        ], $files);
    }

    /**
     * Mengajukan koreksi jam masuk/pulang untuk satu tanggal.
     */
    public function submitCorrection(Employee $employee, CarbonImmutable $workDate, ?CarbonImmutable $checkIn, ?CarbonImmutable $checkOut, string $reason, User $actor): EmployeeRequest
    {
        if ($checkIn === null && $checkOut === null) {
            throw new BusinessRuleException('Isi jam masuk atau jam pulang yang benar.');
        }

        if ($workDate->isFuture()) {
            throw new BusinessRuleException('Koreksi hanya untuk tanggal yang sudah lewat atau hari ini.');
        }

        if ($checkIn !== null && $checkOut !== null && $checkOut->lessThanOrEqualTo($checkIn)) {
            throw new BusinessRuleException('Jam pulang harus setelah jam masuk.');
        }

        $pendingExists = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('kind', RequestKind::AttendanceCorrection)
            ->where('status', RequestStatus::Pending)
            ->whereDate('start_date', $workDate)
            ->exists();

        if ($pendingExists) {
            throw new BusinessRuleException('Sudah ada koreksi absensi yang menunggu untuk tanggal ini.');
        }

        return $this->create($employee, RequestKind::AttendanceCorrection, $actor, [
            'start_date' => $workDate,
            'end_date' => $workDate,
            'days' => 0,
            'reason' => $reason,
        ], [], fn (EmployeeRequest $request) => $request->attendanceCorrection()->create([
            'work_date' => $workDate,
            'check_in_at' => $checkIn,
            'check_out_at' => $checkOut,
        ]));
    }

    public function approve(ApprovalStep $step, User $actor, ?string $note = null): EmployeeRequest
    {
        return $this->decide($step, $actor, ApprovalStepStatus::Approved, $note);
    }

    public function reject(ApprovalStep $step, User $actor, string $note): EmployeeRequest
    {
        if (trim($note) === '') {
            throw new BusinessRuleException('Alasan penolakan wajib diisi.');
        }

        return $this->decide($step, $actor, ApprovalStepStatus::Rejected, $note);
    }

    /**
     * Pemohon membatalkan pengajuan yang belum selesai diproses. HRD boleh membatalkan pengajuan yang sudah disetujui.
     */
    public function cancel(EmployeeRequest $request, User $actor, string $note): EmployeeRequest
    {
        $isOwner = $request->employee->user_id === $actor->id;

        if ($request->status === RequestStatus::Pending && ! $isOwner && ! $actor->isHrd()) {
            throw new BusinessRuleException('Hanya pemohon atau HRD yang bisa membatalkan pengajuan ini.');
        }

        if ($request->status === RequestStatus::Approved && ! $actor->isHrd()) {
            throw new BusinessRuleException('Pengajuan yang sudah disetujui hanya bisa dibatalkan oleh HRD.');
        }

        if (! in_array($request->status, [RequestStatus::Pending, RequestStatus::Approved], true)) {
            throw new BusinessRuleException('Pengajuan ini sudah tidak bisa dibatalkan.');
        }

        return DB::transaction(function () use ($request, $actor, $note): EmployeeRequest {
            if ($request->status === RequestStatus::Approved) {
                $this->revertEffects($request);
            }

            $request->approvalSteps()
                ->whereIn('status', [ApprovalStepStatus::Pending, ApprovalStepStatus::Waiting])
                ->update(['status' => ApprovalStepStatus::Cancelled, 'note' => $note, 'acted_by_user_id' => $actor->id, 'acted_at' => now()]);

            $request->update(['status' => RequestStatus::Cancelled, 'decided_at' => now()]);

            return $request->refresh();
        });
    }

    public function canAct(ApprovalStep $step, User $user): bool
    {
        if ($step->status !== ApprovalStepStatus::Pending) {
            return false;
        }

        $actorEmployeeId = $user->employee?->id;

        if ($actorEmployeeId !== null && $actorEmployeeId === $step->employeeRequest->employee_id) {
            return false;
        }

        if ($step->approver_employee_id !== null) {
            return $actorEmployeeId === $step->approver_employee_id;
        }

        return $step->approver_role !== null && $user->hasRole($step->approver_role);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $files
     * @param  (callable(EmployeeRequest): mixed)|null  $afterCreate
     */
    private function create(Employee $employee, RequestKind $kind, User $actor, array $attributes, array $files, ?callable $afterCreate = null): EmployeeRequest
    {
        $steps = $this->router->resolve($employee, $kind);

        $request = DB::transaction(function () use ($employee, $kind, $actor, $attributes, $files, $afterCreate, $steps): EmployeeRequest {
            $request = EmployeeRequest::create([
                ...$attributes,
                'code' => $this->nextCode($kind),
                'employee_id' => $employee->id,
                'kind' => $kind,
                'status' => RequestStatus::Pending,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($steps as $index => $step) {
                $request->approvalSteps()->create([
                    ...$step,
                    'sort_order' => $index + 1,
                    'status' => $index === 0 ? ApprovalStepStatus::Pending : ApprovalStepStatus::Waiting,
                ]);
            }

            foreach ($files as $file) {
                $request->attachments()->create([
                    'disk' => 'local',
                    'path' => $file->store('lampiran/'.now()->format('Y/m'), 'local'),
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => (int) $file->getSize(),
                    'uploaded_by_user_id' => $actor->id,
                ]);
            }

            if ($afterCreate !== null) {
                $afterCreate($request);
            }

            if ($steps === []) {
                $this->finalize($request);
            }

            return $request->refresh();
        });

        $this->notifyCurrentApprovers($request);

        return $request;
    }

    private function decide(ApprovalStep $step, User $actor, ApprovalStepStatus $decision, ?string $note): EmployeeRequest
    {
        $request = DB::transaction(function () use ($step, $actor, $decision, $note): EmployeeRequest {
            $step = ApprovalStep::query()->lockForUpdate()->findOrFail($step->id);

            if (! $this->canAct($step, $actor)) {
                throw new BusinessRuleException('Anda tidak berwenang memproses tahap ini, atau tahap ini sudah diproses.');
            }

            $step->update(['status' => $decision, 'acted_by_user_id' => $actor->id, 'acted_at' => now(), 'note' => $note]);
            $request = $step->employeeRequest;

            if ($decision === ApprovalStepStatus::Rejected) {
                $request->approvalSteps()->where('status', ApprovalStepStatus::Waiting)->update(['status' => ApprovalStepStatus::Cancelled]);
                $request->update(['status' => RequestStatus::Rejected, 'decided_at' => now()]);

                return $request->refresh();
            }

            $next = $request->approvalSteps()->where('status', ApprovalStepStatus::Waiting)->orderBy('sort_order')->first();

            if ($next !== null) {
                $next->update(['status' => ApprovalStepStatus::Pending]);
            } else {
                $this->finalize($request);
            }

            return $request->refresh();
        });

        if ($request->status === RequestStatus::Pending) {
            $this->notifyCurrentApprovers($request);
        } else {
            $request->employee->user?->notify(new RequestDecided($request));
        }

        return $request;
    }

    private function finalize(EmployeeRequest $request): void
    {
        $request->update(['status' => RequestStatus::Approved, 'decided_at' => now()]);
        $this->applyEffects($request);
    }

    private function applyEffects(EmployeeRequest $request): void
    {
        $request->loadMissing(['employee.shift', 'leaveType', 'attendanceCorrection']);

        if ($request->kind === RequestKind::AttendanceCorrection) {
            $this->applyCorrection($request);

            return;
        }

        $leaveType = $request->leaveType;

        foreach ($this->calendar->workDays($request->employee, $request->start_date, $request->end_date) as $day) {
            Attendance::query()->updateOrCreate(
                ['employee_id' => $request->employee_id, 'work_date' => $day],
                [
                    'shift_id' => $request->employee->shift_id,
                    'status' => $leaveType->category->attendanceStatus(),
                    'late_minutes' => 0,
                    'employee_request_id' => $request->id,
                    'note' => $request->code,
                ],
            );
        }

        if ($leaveType->deducts_balance) {
            $this->balanceFor($request->employee, $request->start_date->year)->increment('used_days', $request->days);
        }
    }

    private function applyCorrection(EmployeeRequest $request): void
    {
        $correction = $request->attendanceCorrection;
        $attendance = Attendance::query()->firstOrNew(['employee_id' => $request->employee_id, 'work_date' => $correction->work_date]);

        $attendance->fill([
            'shift_id' => $request->employee->shift_id,
            'check_in_at' => $correction->check_in_at ?? $attendance->check_in_at,
            'check_out_at' => $correction->check_out_at ?? $attendance->check_out_at,
            'check_in_source' => $correction->check_in_at !== null ? AttendanceSource::Manual : $attendance->check_in_source,
            'check_out_source' => $correction->check_out_at !== null ? AttendanceSource::Manual : $attendance->check_out_source,
            'status' => AttendanceStatus::Present,
            'late_minutes' => 0,
            'is_locked' => true,
            'note' => 'Koreksi '.$request->code,
        ]);

        $shift = $request->employee->shift;

        if ($shift !== null && $attendance->check_in_at !== null) {
            $start = $shift->startsAt($correction->work_date);

            if ($attendance->check_in_at->greaterThan($start->addMinutes($shift->late_tolerance_minutes))) {
                $attendance->status = AttendanceStatus::Late;
                $attendance->late_minutes = (int) $start->diffInMinutes($attendance->check_in_at);
            }
        }

        $attendance->save();
    }

    private function revertEffects(EmployeeRequest $request): void
    {
        $request->loadMissing(['employee.shift', 'leaveType']);

        if ($request->kind === RequestKind::AttendanceCorrection) {
            Attendance::query()
                ->where('employee_id', $request->employee_id)
                ->whereDate('work_date', $request->start_date)
                ->update(['is_locked' => false]);
            $this->processor->process($request->employee, $request->start_date);

            return;
        }

        $attendances = Attendance::query()->where('employee_request_id', $request->id)->get();

        foreach ($attendances as $attendance) {
            $attendance->delete();
            $this->processor->process($request->employee, $attendance->work_date);
        }

        if ($request->leaveType?->deducts_balance) {
            $this->balanceFor($request->employee, $request->start_date->year)->decrement('used_days', $request->days);
        }
    }

    private function ensureNoOverlap(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $overlap = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('kind', array_map(fn (LeaveCategory $category): RequestKind => $category->requestKind(), LeaveCategory::cases()))
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->first();

        if ($overlap !== null) {
            throw new BusinessRuleException("Tanggal bentrok dengan pengajuan {$overlap->code} ({$overlap->status->getLabel()}).");
        }
    }

    private function ensureBalance(Employee $employee, CarbonImmutable $start, CarbonImmutable $end, int $days): void
    {
        if ($start->year !== $end->year) {
            throw new BusinessRuleException('Cuti yang melewati pergantian tahun harus diajukan terpisah per tahun.');
        }

        $balance = $this->balanceFor($employee, $start->year);
        $pendingDays = (float) EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Pending)
            ->whereHas('leaveType', fn ($query) => $query->where('deducts_balance', true))
            ->whereYear('start_date', $start->year)
            ->sum('days');

        $available = $balance->remainingDays() - $pendingDays;

        if ($days > $available) {
            throw new BusinessRuleException(sprintf('Saldo cuti tidak cukup. Sisa %s hari (setelah dikurangi pengajuan yang menunggu), diajukan %d hari.', rtrim(rtrim(number_format($available, 1, ',', ''), '0'), ','), $days));
        }
    }

    private function balanceFor(Employee $employee, int $year): LeaveBalance
    {
        return LeaveBalance::query()->firstOrCreate(
            ['employee_id' => $employee->id, 'year' => $year],
            ['entitled_days' => 0, 'carried_over_days' => 0, 'used_days' => 0],
        );
    }

    private function nextCode(RequestKind $kind): string
    {
        $prefix = $kind->codePrefix().'/'.now()->format('Ym').'/';

        $last = EmployeeRequest::withTrashed()
            ->where('code', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('code')
            ->value('code');

        $number = $last === null ? 1 : ((int) substr($last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    private function notifyCurrentApprovers(EmployeeRequest $request): void
    {
        $step = $request->approvalSteps()->where('status', ApprovalStepStatus::Pending)->first();

        if ($step === null) {
            return;
        }

        $users = $step->approver_employee_id !== null
            ? User::query()->whereHas('employee', fn ($query) => $query->whereKey($step->approver_employee_id))->get()
            : User::role($step->approver_role)->where('is_active', true)->get()
                ->reject(fn (User $user): bool => $user->employee?->id === $request->employee_id);

        Notification::send($users, new ApprovalNeeded($request));
    }
}
