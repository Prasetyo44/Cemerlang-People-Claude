<?php

namespace App\Http\Requests\Api;

use App\Enums\OvertimeResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordOvertimeResultRequest extends FormRequest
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
            'result' => ['required', Rule::enum(OvertimeResult::class)],
            'note' => ['required', 'string', 'max:2000'],
            'follow_up' => ['nullable', 'string', 'max:2000'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ];
    }
}
