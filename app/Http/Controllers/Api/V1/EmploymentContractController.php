<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\EmploymentContract;
use App\Models\User;
use App\Services\EmploymentContractService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Kontrak kerja milik karyawan yang login: dibaca dan ditandatangani dengan jari dari HP.
 */
class EmploymentContractController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $contracts = EmploymentContract::query()
            ->with('employee')
            ->where('employee_id', $user->employee?->id ?? 0)
            ->whereIn('status', [ContractStatus::AwaitingEmployee, ContractStatus::Signed])
            ->latest('id')
            ->get();

        return response()->json(['data' => $contracts->map(fn (EmploymentContract $contract): array => $this->present($contract, $user))->values()]);
    }

    public function sign(Request $request, EmploymentContract $contract, EmploymentContractService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate([
            'signature' => ['required', 'file', 'mimes:png', 'max:2048'],
            'agreed' => ['accepted'],
        ], [
            'signature.required' => 'Tanda tangani dulu di kotak yang tersedia.',
            'agreed.accepted' => 'Centang pernyataan bahwa Anda sudah membaca dan menyetujui isi kontrak.',
        ]);

        /** @var UploadedFile $signature */
        $signature = $request->file('signature');
        $device = $user->device;

        try {
            $service->signAsEmployee($contract, $user, true, $signature, $request->ip(), 'Aplikasi HP · '.($device?->device_name ?? 'perangkat terdaftar').($device?->app_version ? ' · v'.$device->app_version : ''));
        } catch (BusinessRuleException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['message' => 'Kontrak ditandatangani. Terima kasih!', 'data' => $this->present($contract->refresh(), $user)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(EmploymentContract $contract, User $user): array
    {
        return [
            'id' => $contract->id,
            'code' => $contract->code,
            'type_label' => $contract->type->getLabel(),
            'title' => $contract->type->title(),
            'status' => $contract->status->value,
            'status_label' => $contract->status->getLabel(),
            'can_sign' => EmploymentContractService::canSignAsEmployee($user, $contract),
            'start_date' => $contract->start_date->toDateString(),
            'end_date' => $contract->end_date?->toDateString(),
            'position' => $contract->position_name,
            'wage' => $contract->wageText($user),
            'body' => $contract->bodyFor($user),
            'company_signer' => $contract->company_signer_name,
            'company_signed_at' => $contract->company_signed_at?->toIso8601String(),
            'employee_signed_at' => $contract->employee_signed_at?->toIso8601String(),
            'print_url' => route('contracts.print', $contract),
        ];
    }
}
