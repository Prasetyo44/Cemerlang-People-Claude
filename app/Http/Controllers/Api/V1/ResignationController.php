<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ExitStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\EmployeeExit;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmployeeExitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pengajuan pengunduran diri dari HP: ajukan, lihat status dan daftar pengembalian, atau batalkan selama belum diproses.
 */
class ResignationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $exits = EmployeeExit::query()->where('employee_id', $user->employee?->id ?? 0)->latest('id')->get();
        $notice = (int) Setting::get('offboarding.resign_notice_days');

        return response()->json([
            'notice_days' => $notice,
            'earliest_last_day' => today()->addDays($notice)->toDateString(),
            'can_submit' => $exits->every(fn (EmployeeExit $exit): bool => ! $exit->status->isOpen()),
            'data' => $exits->map(fn (EmployeeExit $exit): array => $this->present($exit, $user))->values(),
        ]);
    }

    public function store(Request $request, EmployeeExitService $service): JsonResponse
    {
        $data = $request->validate([
            'last_working_day' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ], [], ['last_working_day' => 'hari kerja terakhir', 'reason' => 'alasan']);

        try {
            $exit = $service->submitResignation($request->user(), $data['last_working_day'], $data['reason']);
        } catch (BusinessRuleException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['message' => 'Pengajuan resign terkirim ke HRD.', 'data' => $this->present($exit, $request->user())], 201);
    }

    public function cancel(Request $request, EmployeeExit $exit, EmployeeExitService $service): JsonResponse
    {
        abort_unless($exit->employee_id === $request->user()->employee?->id, 403, 'Pengajuan ini bukan milik Anda.');

        try {
            $service->cancel($exit, $request->user());
        } catch (BusinessRuleException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['message' => 'Pengajuan dibatalkan.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(EmployeeExit $exit, User $user): array
    {
        return [
            'id' => $exit->id,
            'code' => $exit->code,
            'type_label' => $exit->type->getLabel(),
            'status' => $exit->status->value,
            'status_label' => $exit->status->getLabel(),
            'submitted_on' => $exit->submitted_on->toDateString(),
            'last_working_day' => $exit->last_working_day->toDateString(),
            'reason' => $exit->reason,
            'decision_note' => $exit->decision_note,
            'checklist' => $exit->checklistItems(),
            'can_cancel' => $exit->status === ExitStatus::Submitted && $exit->employee->user_id === $user->id,
        ];
    }
}
