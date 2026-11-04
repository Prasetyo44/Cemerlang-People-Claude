<?php

namespace App\Http\Resources;

use App\Models\GatePass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GatePass
 */
class GatePassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->getLabel(),
            'person_name' => $this->person_name,
            'department' => $this->employee?->department?->name,
            'permit_code' => $this->employeeRequest?->code,
            'without_permit' => $this->without_permit,
            'vehicle_type' => $this->vehicle_type->value,
            'vehicle_label' => $this->vehicle_type->getLabel(),
            'needs_cabin_photo' => $this->vehicle_type->needsCabinPhoto(),
            'is_company_vehicle' => $this->is_company_vehicle,
            'vehicle_plate' => $this->vehicle_plate,
            'driver_name' => $this->driver_name,
            'delivery_note_number' => $this->delivery_note_number,
            'destination' => $this->destination,
            'purpose' => $this->purpose,
            'goods' => $this->goods,
            'out_at' => $this->out_at->toIso8601String(),
            'out_by' => $this->outBy?->name,
            'out_note' => $this->out_note,
            'in_at' => $this->in_at?->toIso8601String(),
            'in_by' => $this->inBy?->name,
            'in_note' => $this->in_note,
            'is_outside' => $this->isOutside(),
            'photo_count' => $this->attachments()->count(),
        ];
    }
}
