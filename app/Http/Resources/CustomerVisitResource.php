<?php

namespace App\Http\Resources;

use App\Models\CustomerVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CustomerVisit
 */
class CustomerVisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'category_label' => $this->category->getLabel(),
            'activities' => $this->activities?->map->value->values()->all() ?? [],
            'activities_label' => $this->activitiesLabel(),
            'customer_name' => $this->customer_name,
            'address' => $this->address,
            'contact_person' => $this->contact_person,
            'store_code' => $this->store_code,
            'reference_no' => $this->reference_no,
            'outcome' => $this->outcome->value,
            'outcome_label' => $this->outcome->getLabel(),
            'notes' => $this->notes,
            'next_action' => $this->next_action,
            'follow_up_on' => $this->follow_up_on?->toDateString(),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'accuracy_m' => $this->accuracy_m,
            'captured_at' => $this->captured_at->toIso8601String(),
            'received_at' => $this->created_at->toIso8601String(),
        ];
    }
}
