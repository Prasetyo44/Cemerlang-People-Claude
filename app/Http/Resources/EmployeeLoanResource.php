<?php

namespace App\Http\Resources;

use App\Models\EmployeeLoan;
use App\Services\EmployeeLoanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kasbon untuk aplikasi Android, termasuk tombol yang boleh dipakai pengguna ini.
 *
 * @mixin EmployeeLoan
 */
class EmployeeLoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(EmployeeLoanService::class);
        $paid = $this->paidAmount();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'employee' => $this->employee?->name,
            'department' => $this->employee?->department?->name,
            'amount' => $this->amount,
            'installments' => $this->installments,
            'installment_amount' => $this->installment_amount,
            'paid_amount' => $paid,
            'remaining_amount' => max(0, $this->amount - $paid),
            'reason' => $this->reason,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'decision_note' => $this->decision_note,
            'decided_by' => $this->decidedBy?->employee?->name ?? $this->decidedBy?->name,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'can' => [
                'decide' => $service->canDecide($this->resource, $request->user()),
                'cancel' => $service->canCancel($this->resource, $request->user()),
            ],
        ];
    }
}
