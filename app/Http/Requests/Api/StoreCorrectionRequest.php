<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreCorrectionRequest extends FormRequest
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
            'check_in_time' => ['nullable', 'date_format:H:i', 'required_without:check_out_time'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'check_out_next_day' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
