<?php

namespace App\Http\Resources;

use App\Models\RepairTicket;
use App\Models\RepairTicketEvent;
use App\Services\RepairTicketService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * E-Tiket perbaikan untuk aplikasi Android, termasuk tombol apa saja yang boleh dipakai pengguna ini.
 *
 * @mixin RepairTicket
 */
class RepairTicketResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(RepairTicketService::class);
        $user = $request->user();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'priority' => $this->priority->value,
            'priority_label' => $this->priority->getLabel(),
            'asset_type_label' => $this->asset_type->getLabel(),
            'asset_name' => $this->asset_name,
            'asset_code' => $this->asset_code,
            'location' => $this->location,
            'incident_date' => $this->incident_date->toDateString(),
            'asset_condition_label' => $this->asset_condition->getLabel(),
            'description' => $this->description,
            'impact' => $this->impact,
            'contact' => $this->contact,
            'requester' => $this->requester?->name,
            'requester_employee_id' => $this->requester_employee_id,
            'asset_type' => $this->asset_type->value,
            'asset_condition' => $this->asset_condition->value,
            'department' => $this->department?->name,
            'method' => $this->method?->value,
            'method_label' => $this->method?->getLabel(),
            'diagnosis' => $this->diagnosis,
            'plan' => $this->plan,
            'pic' => $this->pic?->name,
            'pic_employee_id' => $this->pic_employee_id,
            'target_date' => $this->target_date?->toDateString(),
            'is_overdue' => $this->isOverdue(),
            'work_done' => $this->work_done,
            'test_result' => $this->test_result,
            'actual_cost' => $this->actual_cost,
            'photo_count' => $this->attachments()->count(),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            'events' => $this->whenLoaded('events', fn () => $this->events->sortByDesc('id')->values()->map(fn (RepairTicketEvent $event): array => [
                'action' => $event->action,
                'note' => $event->note,
                'actor' => $event->actor_name,
                'at' => $event->created_at->toIso8601String(),
            ])),
            'can' => [
                'assess' => $service->canAssess($this->resource, $user),
                'work' => $service->canWork($this->resource, $user),
                'verify' => $service->canVerify($this->resource, $user),
                'edit' => $service->canEdit($this->resource, $user),
                'cancel' => $service->canCancel($this->resource, $user),
            ],
        ];
    }
}
