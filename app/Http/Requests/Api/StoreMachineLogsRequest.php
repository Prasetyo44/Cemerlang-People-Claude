<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreMachineLogsRequest extends FormRequest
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
            'serial' => ['required', 'string'],
            'events' => ['present', 'array', 'max:500'],
            'events.*.userId' => ['required', 'string', 'max:30'],
            'events.*.timestamp' => ['required', 'date'],
            'events.*.punch' => ['nullable', 'integer'],
        ];
    }
}
