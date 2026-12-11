<?php

namespace App\Http\Resources;

use App\Models\OvertimeParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OvertimeParticipant
 */
class OvertimeParticipantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee' => ['id' => $this->employee_id, 'nik' => $this->employee?->nik, 'name' => $this->employee?->name],
            'actual_minutes' => $this->actual_minutes,
            'paid_hours' => $this->paid_hours,
            'multiplier' => $this->multiplier,
            'meal_allowance' => $this->meal_allowance,
            'quantity' => $this->quantity,
            'calculation_note' => $this->calculation_note,
            'result' => $this->result?->value,
            'result_label' => $this->result?->getLabel(),
            'result_note' => $this->result_note,
            'follow_up' => $this->follow_up,
            'addition_status' => $this->addition_status?->value,
            'addition_label' => $this->addition_status?->getLabel(),
            'addition_reason' => $this->addition_reason,
            'addition_note' => $this->addition_note,
        ];
    }
}
