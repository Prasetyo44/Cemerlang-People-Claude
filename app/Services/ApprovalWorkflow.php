<?php

namespace App\Services;

use App\Contracts\Approvable;
use App\Enums\ApprovalStepStatus;
use App\Enums\RequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\ApprovalStep;
use App\Models\User;
use App\Notifications\ApprovalNeeded;
use App\Notifications\RequestDecided;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Mesin approval bersama: membuat tahapan dari aturan di panel, memproses keputusan tiap tahap, dan memberi notifikasi.
 */
class ApprovalWorkflow
{
    public function __construct(private ApprovalRouter $router) {}

    /**
     * Membuat tahapan untuk pengajuan baru. Tanpa tahap berarti langsung disetujui. Panggil di dalam transaksi.
     */
    public function start(Approvable&Model $subject): void
    {
        $requester = $subject->approvalRequester();
        $steps = $this->router->resolve($requester, $subject->approvalKind());

        foreach ($steps as $index => $step) {
            $subject->approvalSteps()->create([
                ...$step,
                'requester_employee_id' => $requester->id,
                'sort_order' => $index + 1,
                'status' => $index === 0 ? ApprovalStepStatus::Pending : ApprovalStepStatus::Waiting,
            ]);
        }

        if ($steps === []) {
            $this->complete($subject);
        }

        DB::afterCommit(fn () => $this->notifyCurrentApprovers($subject));
    }

    public function approve(ApprovalStep $step, User $actor, ?string $note = null): Approvable&Model
    {
        return $this->decide($step, $actor, ApprovalStepStatus::Approved, $note);
    }

    public function reject(ApprovalStep $step, User $actor, string $note): Approvable&Model
    {
        if (trim($note) === '') {
            throw new BusinessRuleException('Alasan penolakan wajib diisi.');
        }

        return $this->decide($step, $actor, ApprovalStepStatus::Rejected, $note);
    }

    /**
     * Menutup tahap yang belum diproses dan menandai pengajuan dibatalkan. Hak membatalkan diperiksa pemanggil.
     */
    public function cancel(Approvable&Model $subject, User $actor, string $note): void
    {
        $subject->approvalSteps()
            ->whereIn('status', [ApprovalStepStatus::Pending, ApprovalStepStatus::Waiting])
            ->update(['status' => ApprovalStepStatus::Cancelled, 'note' => $note, 'acted_by_user_id' => $actor->id, 'acted_at' => now()]);

        $subject->update(['status' => RequestStatus::Cancelled, 'decided_at' => now()]);
    }

    public function canAct(ApprovalStep $step, User $user): bool
    {
        if ($step->status !== ApprovalStepStatus::Pending) {
            return false;
        }

        $actorEmployeeId = $user->employee?->id;

        if ($actorEmployeeId !== null && in_array($actorEmployeeId, $step->approvable->approvalExcludedEmployeeIds(), true)) {
            return false;
        }

        if ($step->approver_employee_id !== null) {
            return $actorEmployeeId === $step->approver_employee_id;
        }

        return $step->approver_role !== null && $user->hasRole($step->approver_role);
    }

    private function decide(ApprovalStep $step, User $actor, ApprovalStepStatus $decision, ?string $note): Approvable&Model
    {
        $subject = DB::transaction(function () use ($step, $actor, $decision, $note): Approvable&Model {
            $step = ApprovalStep::query()->lockForUpdate()->findOrFail($step->id);

            if (! $this->canAct($step, $actor)) {
                throw new BusinessRuleException('Anda tidak berwenang memproses tahap ini, atau tahap ini sudah diproses.');
            }

            if (in_array($step->approvable_type, FeatureSwitch::disabledMorphTypes(), true)) {
                throw new BusinessRuleException('Fitur pengajuan ini sedang dinonaktifkan oleh Tim IT.');
            }

            /** @var Approvable&Model $subject */
            $subject = $step->approvable;
            app($subject->approvalHandler())->beforeDecision($subject);

            $step->update(['status' => $decision, 'acted_by_user_id' => $actor->id, 'acted_at' => now(), 'note' => $note]);

            if ($decision === ApprovalStepStatus::Rejected) {
                $subject->approvalSteps()->where('status', ApprovalStepStatus::Waiting)->update(['status' => ApprovalStepStatus::Cancelled]);
                $subject->update(['status' => RequestStatus::Rejected, 'decided_at' => now()]);

                return $subject->refresh();
            }

            $next = $subject->approvalSteps()->where('status', ApprovalStepStatus::Waiting)->orderBy('sort_order')->first();

            if ($next !== null) {
                $next->update(['status' => ApprovalStepStatus::Pending]);
            } else {
                $this->complete($subject);
            }

            return $subject->refresh();
        });

        if ($subject->status === RequestStatus::Pending) {
            $this->notifyCurrentApprovers($subject);
        } else {
            $subject->approvalRequester()->user?->notify(new RequestDecided($subject));
        }

        return $subject;
    }

    private function complete(Approvable&Model $subject): void
    {
        $subject->update(['status' => RequestStatus::Approved, 'decided_at' => now()]);
        app($subject->approvalHandler())->approved($subject);
    }

    private function notifyCurrentApprovers(Approvable&Model $subject): void
    {
        $step = $subject->approvalSteps()->where('status', ApprovalStepStatus::Pending)->first();

        if ($step === null) {
            return;
        }

        $excluded = $subject->approvalExcludedEmployeeIds();
        $users = $step->approver_employee_id !== null
            ? User::query()->whereHas('employee', fn ($query) => $query->whereKey($step->approver_employee_id))->get()
            : User::role($step->approver_role)->where('is_active', true)->get()
                ->reject(fn (User $user): bool => in_array($user->employee?->id, $excluded, true));

        Notification::send($users, new ApprovalNeeded($subject));
    }
}
