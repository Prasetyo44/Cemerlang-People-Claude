<?php

namespace App\Http\Requests\Api;

use App\Enums\OvertimeTiming;
use App\Services\OvertimeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOvertimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'work_date' => ['required', 'date_format:Y-m-d'],
            'timing' => ['required', Rule::enum(OvertimeTiming::class)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'work_description' => ['required', 'string', 'max:2000'],
            'location' => ['required', 'string', 'max:255'],
            'participant_ids' => ['required', 'array', 'min:1', 'max:'.OvertimeService::MAX_PARTICIPANTS],
            'participant_ids.*' => ['integer', 'distinct'],
            'overtime_type_id' => ['nullable', 'integer', 'exists:overtime_types,id'],
        ];
    }
}
