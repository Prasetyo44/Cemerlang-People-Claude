<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Contracts\ApprovalHandler;
use App\Enums\ApprovalStepStatus;
use App\Enums\OvertimeAdditionStatus;
use App\Enums\OvertimePayMethod;
use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Enums\PositionLevel;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Surat Perintah Lembur (SPL): diajukan kepala bagian sebelum lembur dimulai, disetujui Manager lalu HRD,
 * kemudian jam lembur dihitung dari absensi aktual dan hasil pekerjaan diisi setelah selesai.
 */
class OvertimeService implements ApprovalHandler
{
    public const MAX_PARTICIPANTS = 200;

    public function __construct(
        private ApprovalWorkflow $workflow,
        private WorkCalendar $calendar,
        private OvertimeCalculator $calculator,
    ) {}

    /**
     * @param  list<int>  $participantIds
     */
    /**
     * Kepala ke atas, atau jabatan yang dicentang HRD "Boleh membuat SPL lembur" (misalnya Admin Produksi).
     */
    public static function employeeCanSubmit(Employee $employee): bool
    {
        return $employee->positionLevel()->value >= PositionLevel::Kepala->value
            || $employee->position?->can_submit_overtime === true;
    }

    public static function userCanSubmit(User $user): bool
    {
        return $user->isHrd() || ($user->employee !== null && self::employeeCanSubmit($user->employee));
    }

    public function submit(
        Employee $requester,
        User $actor,
        CarbonImmutable $workDate,
        OvertimeTiming $timing,
        string $startTime,
        string $endTime,
        int $breakMinutes,
        string $workDescription,
        string $location,
        array $participantIds,
        ?OvertimeType $type = null,
    ): OvertimeRequest {
        $type ??= OvertimeType::default();

        if ($type !== null && ! $type->is_active) {
            throw new BusinessRuleException("Jenis lembur {$type->name} sudah tidak aktif.");
        }

        if (! $actor->isHrd() && ! self::employeeCanSubmit($requester)) {
            throw new BusinessRuleException('SPL hanya bisa diajukan oleh Kepala bagian ke atas, jabatan yang diizinkan HRD (misalnya admin), atau oleh HRD.');
        }

        $participantIds = array_values(array_unique(array_map('intval', $participantIds)));

        if ($participantIds === [] || count($participantIds) > self::MAX_PARTICIPANTS) {
            throw new BusinessRuleException('Pilih 1 sampai '.self::MAX_PARTICIPANTS.' karyawan.');
        }

        $participants = Employee::query()->whereKey($participantIds)->with(['shift', 'department.parent', 'position'])->get();

        if ($participants->count() !== count($participantIds)) {
            throw new BusinessRuleException('Ada karyawan yang tidak ditemukan.');
        }

        [$startAt, $endAt] = $this->period($workDate, $timing, $startTime, $endTime, $participants);
        $duration = (int) $startAt->diffInMinutes($endAt);

        if (! $startAt->isFuture()) {
            throw new BusinessRuleException('SPL harus diajukan sebelum lembur dimulai.');
        }

        if ($duration <= 0 || $duration > 24 * 60) {
            throw new BusinessRuleException('Durasi lembur harus lebih dari 0 dan maksimal 24 jam.');
        }

        if ($breakMinutes < 0 || $breakMinutes >= $duration) {
            throw new BusinessRuleException('Menit istirahat harus kurang dari durasi lembur.');
        }

        if (mb_strlen(trim($workDescription)) < 5 || mb_strlen(trim($location)) < 3) {
            throw new BusinessRuleException('Isi pekerjaan dan lokasi lembur.');
        }

        $rows = $participants->map(fn (Employee $employee): array => $this->participantRow($employee, $requester, $actor, $workDate, $timing, $startAt, $endAt))->all();

        return DB::transaction(function () use ($requester, $actor, $workDate, $timing, $startAt, $endAt, $breakMinutes, $workDescription, $location, $rows, $type): OvertimeRequest {
            $request = OvertimeRequest::create([
                'code' => $this->nextCode(),
                'requester_employee_id' => $requester->id,
                'department_id' => $requester->department_id,
                'overtime_type_id' => $type?->id,
                'work_date' => $workDate,
                'timing' => $timing,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'break_minutes' => $breakMinutes,
                'work_description' => trim($workDescription),
                'location' => trim($location),
                'status' => RequestStatus::Pending,
                'created_by_user_id' => $actor->id,
            ]);

            $request->participants()->createMany($rows);
            $this->workflow->start($request);

            return $request->refresh();
        });
    }

    /**
     * Pemohon atau HRD membatalkan SPL sebelum lembur dimulai.
     */
    public function cancel(OvertimeRequest $request, User $actor, string $note): OvertimeRequest
    {
        if (! $this->canCancel($request, $actor)) {
            throw new BusinessRuleException('SPL hanya bisa dibatalkan pemohon atau HRD sebelum lembur dimulai.');
        }

        if (trim($note) === '') {
            throw new BusinessRuleException('Alasan pembatalan wajib diisi.');
        }

        DB::transaction(fn () => $this->workflow->cancel($request, $actor, $note));

        return $request->refresh();
    }

    public function canCancel(OvertimeRequest $request, User $actor): bool
    {
        $isRequester = $actor->employee !== null && $actor->employee->id === $request->requester_employee_id;

        return in_array($request->status, [RequestStatus::Pending, RequestStatus::Approved], true)
            && $request->start_at->isFuture()
            && ($isRequester || $actor->isHrd());
    }

    /**
     * Menambah orang ke SPL yang sudah diajukan, misalnya mendadak butuh tenaga menjelang jam pulang.
     * Bila belum ada yang menyetujui SPL, peserta langsung ikut alur persetujuan SPL. Bila SPL sudah disetujui
     * (sebagian atau seluruhnya), peserta tambahan menunggu satu persetujuan cepat dari penyetuju SPL atau HRD.
     *
     * @param  list<int>  $employeeIds
     * @return Collection<int, OvertimeParticipant>
     */
    public function addParticipants(OvertimeRequest $request, User $actor, array $employeeIds, string $reason): Collection
    {
        if (! $this->canAddParticipants($request, $actor)) {
            throw new BusinessRuleException('Peserta hanya bisa ditambah oleh pemohon SPL atau HRD, selama SPL masih menunggu/disetujui dan lembur belum selesai.');
        }

        if (mb_strlen(trim($reason)) < 5) {
            throw new BusinessRuleException('Alasan penambahan peserta wajib diisi (minimal 5 karakter).');
        }

        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));
        $existing = $request->participants()->pluck('employee_id')->all();

        if ($employeeIds === []) {
            throw new BusinessRuleException('Pilih minimal 1 karyawan yang ditambahkan.');
        }

        if (array_intersect($employeeIds, $existing) !== []) {
            throw new BusinessRuleException('Ada karyawan yang sudah tercantum di SPL ini.');
        }

        if (count($existing) + count($employeeIds) > self::MAX_PARTICIPANTS) {
            throw new BusinessRuleException('Satu SPL maksimal '.self::MAX_PARTICIPANTS.' karyawan.');
        }

        $employees = Employee::query()->whereKey($employeeIds)->with(['shift', 'department.parent', 'position'])->get();

        if ($employees->count() !== count($employeeIds)) {
            throw new BusinessRuleException('Ada karyawan yang tidak ditemukan.');
        }

        $requester = $request->requester;
        $needsQuickApproval = $this->hasApprovedStep($request);
        $rows = $employees->map(fn (Employee $employee): array => [
            ...$this->participantRow($employee, $requester, $actor, $request->work_date, $request->timing, $request->start_at, $request->end_at),
            'addition_status' => $needsQuickApproval ? OvertimeAdditionStatus::Pending : null,
            'addition_reason' => trim($reason),
            'added_by_user_id' => $actor->id,
            'added_at' => now(),
        ])->all();

        $added = DB::transaction(fn (): Collection => collect($request->participants()->createMany($rows))
            ->each(fn (OvertimeParticipant $participant) => $this->calculator->refresh($participant->setRelation('overtimeRequest', $request))));

        activity()->performedOn($request)->causedBy($actor)
            ->withProperties(['attributes' => ['peserta_tambahan' => $employees->pluck('name')->implode(', '), 'alasan' => trim($reason)]])
            ->log('Tambah peserta SPL');

        if ($needsQuickApproval) {
            $names = $employees->pluck('name')->implode(', ');

            $approvers = $this->stepApprovers($request);
            $notify = $approvers->isNotEmpty() ? $approvers : $this->additionApprovers($request);

            $notify->reject(fn (User $user): bool => $user->is($actor))->each(fn (User $user) => $user->notify(new ActivityNotice(
                "Tambahan peserta lembur {$request->code} perlu persetujuan",
                "{$names} · {$request->start_at->format('H:i')}-{$request->end_at->format('H:i')} · Alasan: ".trim($reason),
                $request->approvalUrl(),
                'heroicon-o-user-plus',
                'warning',
            )));
        }

        return $added;
    }

    /**
     * Pemohon atau HRD boleh menambah peserta selama SPL masih berjalan (belum selesai, belum ditolak/dibatalkan).
     */
    public function canAddParticipants(OvertimeRequest $request, User $actor): bool
    {
        $isRequester = $actor->employee !== null && $actor->employee->id === $request->requester_employee_id;

        return in_array($request->status, [RequestStatus::Pending, RequestStatus::Approved], true)
            && $request->end_at->isFuture()
            && ($isRequester || $actor->isHrd());
    }

    /**
     * Menyetujui atau menolak peserta tambahan sekaligus (satu klik). Peserta yang disetujui langsung dihitung lemburnya.
     *
     * @param  list<int>  $participantIds
     */
    public function decideAdditions(OvertimeRequest $request, User $actor, array $participantIds, bool $approve, ?string $note = null): int
    {
        if (! $this->canDecideAdditions($request, $actor)) {
            throw new BusinessRuleException('Peserta tambahan disetujui oleh penyetuju SPL ini atau HRD.');
        }

        if (! $approve && mb_strlen(trim((string) $note)) < 3) {
            throw new BusinessRuleException('Alasan penolakan wajib diisi.');
        }

        $participants = $request->participants()
            ->whereKey(array_map('intval', $participantIds))
            ->where('addition_status', OvertimeAdditionStatus::Pending->value)
            ->with(['overtimeRequest', 'employee.department', 'employee.shift', 'employee.user'])
            ->get();

        if ($participants->isEmpty()) {
            throw new BusinessRuleException('Pilih peserta tambahan yang masih menunggu persetujuan.');
        }

        DB::transaction(function () use ($participants, $actor, $approve, $note): void {
            foreach ($participants as $participant) {
                $participant->update([
                    'addition_status' => $approve ? OvertimeAdditionStatus::Approved : OvertimeAdditionStatus::Rejected,
                    'addition_decided_by_user_id' => $actor->id,
                    'addition_decided_at' => now(),
                    'addition_note' => filled($note) ? trim((string) $note) : null,
                ]);
                $this->calculator->refresh($participant);
            }
        });

        activity()->performedOn($request)->causedBy($actor)
            ->withProperties(['attributes' => ['peserta' => $participants->pluck('employee.name')->implode(', '), 'keputusan' => $approve ? 'Disetujui' : 'Ditolak']])
            ->log($approve ? 'Setujui peserta tambahan SPL' : 'Tolak peserta tambahan SPL');

        foreach ($participants as $participant) {
            $participant->employee->user?->notify(new ActivityNotice(
                $approve ? "Anda ditambahkan ke lembur {$request->code}" : "Tambahan lembur {$request->code} ditolak",
                $approve
                    ? $request->start_at->translatedFormat('l, j M Y H:i').' - '.$request->end_at->format('H:i').' · '.$request->work_description
                    : 'Alasan: '.trim((string) $note),
                $request->approvalUrl(),
                'heroicon-o-clock',
                $approve ? 'success' : 'danger',
            ));
        }

        return $participants->count();
    }

    /**
     * Yang boleh menyetujui peserta tambahan: HRD, atau orang yang sudah menyetujui salah satu tahap SPL ini.
     */
    public function canDecideAdditions(OvertimeRequest $request, User $actor): bool
    {
        if ($request->status !== RequestStatus::Approved && ! $this->hasApprovedStep($request)) {
            return false;
        }

        if (in_array($request->status, [RequestStatus::Rejected, RequestStatus::Cancelled], true)) {
            return false;
        }

        return $actor->isHrd() || $this->additionApprovers($request)->contains(fn (User $user): bool => $user->is($actor));
    }

    /**
     * @return Collection<int, User>
     */
    public function additionApprovers(OvertimeRequest $request): Collection
    {
        return $this->stepApprovers($request)
            ->merge(User::query()->role('hrd')->where('is_active', true)->get())
            ->unique('id')
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function stepApprovers(OvertimeRequest $request): Collection
    {
        $actedBy = $request->approvalSteps()->where('status', ApprovalStepStatus::Approved)->whereNotNull('acted_by_user_id')->pluck('acted_by_user_id');

        return User::query()->whereKey($actedBy)->get();
    }

    private function hasApprovedStep(OvertimeRequest $request): bool
    {
        return $request->status === RequestStatus::Approved
            || $request->approvalSteps()->where('status', ApprovalStepStatus::Approved)->exists();
    }

    /**
     * Mengisi realisasi pekerjaan satu peserta setelah lembur selesai.
     */
    public function recordResult(OvertimeParticipant $participant, User $actor, OvertimeResult $result, string $note, ?string $followUp, ?float $quantity = null): OvertimeParticipant
    {
        $request = $participant->overtimeRequest;
        $type = $request->effectiveType();
        $isPiecework = $type?->pay_method === OvertimePayMethod::PerUnit;

        if ($isPiecework && $result !== OvertimeResult::NotCarriedOut && ($quantity === null || $quantity < 0)) {
            throw new BusinessRuleException('Isi jumlah hasil ('.($type->unit_label ?: 'satuan').') untuk lembur borongan.');
        }

        if ($request->status !== RequestStatus::Approved) {
            throw new BusinessRuleException('Hasil pekerjaan hanya untuk SPL yang sudah disetujui.');
        }

        if (! $participant->isCounted()) {
            throw new BusinessRuleException('Peserta tambahan ini belum disetujui atau ditolak, jadi hasil lemburnya tidak diisi.');
        }

        if (! $this->canRecordResult($participant, $actor)) {
            throw new BusinessRuleException('Hasil pekerjaan diisi oleh peserta, pemohon SPL, atasan peserta, atau HRD.');
        }

        $checkedOut = Attendance::query()->where('employee_id', $participant->employee_id)->whereDate('work_date', $request->work_date)->whereNotNull('check_out_at')->exists();

        if ($request->end_at->isFuture() && ! $checkedOut) {
            throw new BusinessRuleException('Isi hasil setelah lembur selesai.');
        }

        if (mb_strlen(trim($note)) < 5) {
            throw new BusinessRuleException('Isi hasil pekerjaan minimal 5 karakter.');
        }

        if ($result !== OvertimeResult::Done && mb_strlen(trim((string) $followUp)) < 5) {
            throw new BusinessRuleException('Isi kendala dan tindak lanjut.');
        }

        $participant->update([
            'result' => $result,
            'result_note' => trim($note),
            'follow_up' => $result === OvertimeResult::Done ? null : trim((string) $followUp),
            'quantity' => $isPiecework ? ($result === OvertimeResult::NotCarriedOut ? 0 : $quantity) : null,
            'result_by_user_id' => $actor->id,
            'result_at' => now(),
        ]);

        return $participant;
    }

    public function canRecordResult(OvertimeParticipant $participant, User $actor): bool
    {
        $actorEmployeeId = $actor->employee?->id;

        return $actor->isHrd()
            || $actorEmployeeId === $participant->employee_id
            || $actorEmployeeId === $participant->overtimeRequest->requester_employee_id
            || $actor->canSeeEmployee($participant->employee);
    }

    /**
     * Karyawan yang boleh dimasukkan ke SPL oleh pemohon ini.
     *
     * @return Collection<int, Employee>
     */
    public function eligibleParticipants(Employee $requester, User $actor): Collection
    {
        return Employee::query()
            ->where('is_active', true)
            ->whereNotNull('shift_id')
            ->with(['department.parent', 'position'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Employee $employee): bool => $this->isEligible($employee, $requester, $actor))
            ->values();
    }

    /**
     * SPL harus disetujui sebelum lembur dimulai, sama seperti aturan lama.
     *
     * @param  OvertimeRequest  $subject
     */
    public function beforeDecision(Approvable $subject): void
    {
        if (! $subject->start_at->isFuture()) {
            throw new BusinessRuleException('Persetujuan SPL harus selesai sebelum lembur dimulai. Minta kepala bagian mengajukan SPL baru.');
        }
    }

    /**
     * @param  OvertimeRequest  $subject
     */
    public function approved(Approvable $subject): void
    {
        $subject->participants()->with(['overtimeRequest', 'employee.department', 'employee.shift'])->get()
            ->each(function (OvertimeParticipant $participant) use ($subject): void {
                $this->calculator->refresh($participant);

                if ($participant->employee_id !== $subject->requester_employee_id) {
                    $participant->employee->user?->notify(new ActivityNotice(
                        "Anda dijadwalkan lembur ({$subject->code})",
                        $subject->start_at->translatedFormat('l, j M Y H:i').' - '.$subject->end_at->format('H:i').' · '.$subject->work_description,
                        $subject->approvalUrl(),
                        'heroicon-o-clock',
                        'success',
                    ));
                }
            });
    }

    private function isEligible(Employee $employee, Employee $requester, User $actor): bool
    {
        if (! $employee->is_active || $employee->shift_id === null) {
            return false;
        }

        if ($employee->is($requester) || $actor->isHrd()) {
            return true;
        }

        $inDepartment = in_array($requester->department_id, $employee->department?->lineageIds() ?? [], true);

        return $inDepartment && $employee->positionLevel()->value < PositionLevel::Manager->value;
    }

    /**
     * @return array<string, mixed>
     */
    private function participantRow(Employee $employee, Employee $requester, User $actor, CarbonImmutable $workDate, OvertimeTiming $timing, CarbonImmutable $startAt, CarbonImmutable $endAt): array
    {
        if (! $this->isEligible($employee, $requester, $actor)) {
            throw new BusinessRuleException("{$employee->name} tidak bisa dimasukkan: peserta harus aktif, punya shift, berada di departemen Anda, dan di bawah jenjang Manager.");
        }

        $shift = $employee->shiftOn($workDate) ?? $employee->shift;
        $regularStart = $shift->startsAt($workDate);
        $regularEnd = $shift->endsAt($workDate);
        $isWorkDay = $this->calendar->isWorkDay($employee, $workDate);

        match ($timing) {
            OvertimeTiming::DayOff => $isWorkDay
                ? throw new BusinessRuleException("{$workDate->translatedFormat('d M Y')} adalah hari kerja {$employee->name}. Pilih lembur sebelum atau setelah jam kerja.")
                : null,
            OvertimeTiming::BeforeShift => ! $isWorkDay || $endAt->greaterThan($regularStart)
                ? throw new BusinessRuleException("Lembur sebelum jam kerja {$employee->name} harus pada hari kerja dan selesai paling lambat {$regularStart->format('H:i')}.")
                : null,
            OvertimeTiming::AfterShift => ! $isWorkDay || $startAt->lessThan($regularEnd)
                ? throw new BusinessRuleException("Lembur setelah jam kerja {$employee->name} harus pada hari kerja dan mulai paling cepat {$regularEnd->format('H:i')}.")
                : null,
        };

        $overlap = OvertimeParticipant::query()
            ->where('employee_id', $employee->id)
            ->whereHas('overtimeRequest', fn ($query) => $query
                ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
                ->where('start_at', '<', $endAt)
                ->where('end_at', '>', $startAt))
            ->with('overtimeRequest')
            ->first();

        if ($overlap !== null) {
            throw new BusinessRuleException("{$employee->name} sudah ada di {$overlap->overtimeRequest->code} pada jam yang bertabrakan.");
        }

        return ['employee_id' => $employee->id, 'regular_start_at' => $regularStart, 'regular_end_at' => $regularEnd];
    }

    /**
     * Lembur setelah shift malam bisa dimulai keesokan harinya; jam selesai yang lebih awal dari jam mulai berarti lewat tengah malam.
     *
     * @param  Collection<int, Employee>  $participants
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function period(CarbonImmutable $workDate, OvertimeTiming $timing, string $startTime, string $endTime, Collection $participants): array
    {
        $startAt = $workDate->setTimeFromTimeString($startTime);

        if ($timing === OvertimeTiming::AfterShift) {
            $latestRegularEnd = $participants->map(fn (Employee $employee): ?CarbonImmutable => ($employee->shiftOn($workDate) ?? $employee->shift)?->endsAt($workDate))->filter()->max();

            if ($latestRegularEnd !== null && $startAt->lessThan($latestRegularEnd) && $startAt->addDay()->greaterThanOrEqualTo($latestRegularEnd) && ! $latestRegularEnd->isSameDay($workDate)) {
                $startAt = $startAt->addDay();
            }
        }

        $endAt = $startAt->setTimeFromTimeString($endTime);

        return [$startAt, $endAt->lessThanOrEqualTo($startAt) ? $endAt->addDay() : $endAt];
    }

    private function nextCode(): string
    {
        return DocumentNumbering::next('lembur', OvertimeRequest::withTrashed());
    }
}
