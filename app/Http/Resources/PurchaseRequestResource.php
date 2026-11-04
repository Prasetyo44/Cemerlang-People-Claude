<?php

namespace App\Http\Resources;

use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestEvent;
use App\Models\PurchaseRequestLine;
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pengajuan purchase untuk aplikasi Android, termasuk tombol yang boleh dipakai pengguna ini.
 *
 * @mixin PurchaseRequest
 */
class PurchaseRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(PurchaseService::class);
        $user = $request->user();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'requester' => $this->requester?->name,
            'department' => $this->department?->name,
            'purpose' => $this->purpose,
            'needed_date' => $this->needed_date->toDateString(),
            'is_urgent' => $this->is_urgent,
            'delivery_location' => $this->delivery_location,
            'vendor_suggestion' => $this->vendor_suggestion,
            'vendor_url' => $this->vendor_url,
            'extra_cost' => $this->extra_cost,
            'total' => $this->total,
            'supervisor' => $this->supervisor?->name,
            'final_approver' => $this->finalApprover?->name,
            'decision_note' => $this->decision_note,
            'repair_ticket' => $this->repairTicket?->code,
            'supplier' => $this->supplier,
            'order_number' => $this->order_number,
            'received_on' => $this->received_on?->toDateString(),
            'photo_count' => $this->attachments()->count(),
            'created_at' => $this->created_at->toIso8601String(),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (PurchaseRequestLine $line): array => [
                'name' => $line->name,
                'specification' => $line->specification,
                'category_label' => $line->category->getLabel(),
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit,
                'unit_price' => $line->unit_price,
                'total' => $line->total,
            ])->values()),
            'events' => $this->whenLoaded('events', fn () => $this->events->sortByDesc('id')->values()->map(fn (PurchaseRequestEvent $event): array => [
                'action' => $event->action,
                'note' => $event->note,
                'actor' => $event->actor_name,
                'at' => $event->created_at->toIso8601String(),
            ])),
            'can' => [
                'decide' => $service->canDecide($this->resource, $user),
                'cancel' => $service->canCancel($this->resource, $user),
            ],
        ];
    }
}
