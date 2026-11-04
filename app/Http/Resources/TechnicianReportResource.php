<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use App\Models\TechnicianReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TechnicianReport
 */
class TechnicianReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'form' => $this->form->value,
            'form_label' => $this->form->getLabel(),
            'title' => $this->form->title(),
            'employee_name' => $this->employee->name,
            'visit_date' => $this->visit_date->toDateString(),
            'customer_name' => $this->customer_name,
            'contact_person' => $this->contact_person,
            'address' => $this->address,
            'phone' => $this->phone,
            'sales_name' => $this->sales_name,
            'topic' => $this->topic,
            'purposes' => $this->purposes?->map->value->values()->all() ?? [],
            'purposes_label' => $this->purposesLabel(),
            'details' => (object) ($this->details ?? []),
            'report' => $this->report,
            'conclusion' => $this->conclusion,
            'customer_signer_name' => $this->customer_signer_name,
            'has_customer_signature' => $this->customer_signature_path !== null,
            'photos' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn (Attachment $photo): array => [
                'id' => $photo->id,
                'name' => $photo->original_name,
            ])->values()->all()),
            'can_edit' => $request->user()?->can('update', $this->resource) ?? false,
            'share_url' => $this->shareUrl(),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
