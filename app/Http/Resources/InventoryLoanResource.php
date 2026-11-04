<?php

namespace App\Http\Resources;

use App\Enums\LoanStatus;
use App\Models\InventoryLoan;
use App\Services\InventoryLoanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Peminjaman inventaris untuk aplikasi Android, termasuk tombol yang boleh dipakai pengguna ini.
 *
 * @mixin InventoryLoan
 */
class InventoryLoanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(InventoryLoanService::class);
        $user = $request->user();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'item' => $this->item?->name,
            'item_code' => $this->item?->code,
            'department' => $this->item?->department?->name,
            'quantity' => $this->quantity,
            'unit' => $this->item?->unit,
            'borrower' => $this->borrower?->name,
            'handover' => $this->handover?->name,
            'approver' => $this->approver?->name,
            'start_date' => $this->start_date->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'is_overdue' => $this->isOverdue(),
            'purpose' => $this->purpose,
            'location' => $this->location,
            'accessories' => $this->accessories,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'decision_note' => $this->decision_note,
            'handover_note' => $this->handover_note,
            'return_condition_label' => $this->return_condition?->getLabel(),
            'return_note' => $this->return_note,
            'photo_count' => $this->attachments()->count(),
            'created_at' => $this->created_at->toIso8601String(),
            'can' => [
                'decide' => $service->canDecide($this->resource, $user),
                'cancel' => $service->canCancel($this->resource, $user),
                'hand_over' => $service->canHandOver($this->resource, $user),
                'confirm_receipt' => $service->canConfirmReceipt($this->resource, $user),
                'physical_receipt' => $this->status === LoanStatus::AwaitingReceipt && $user->employee?->id === $this->handover_employee_id,
                'receive_return' => $service->canReceiveReturn($this->resource, $user),
            ],
        ];
    }
}
