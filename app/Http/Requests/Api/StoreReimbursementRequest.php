<?php

namespace App\Http\Requests\Api;

use App\Services\ReimbursementService;
use Illuminate\Foundation\Http\FormRequest;

class StoreReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kirim sebagai multipart: items[0][expense_date], items[0][description], items[0][amount], items[0][receipts][].
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:'.ReimbursementService::MAX_ITEMS],
            'items.*.expense_date' => ['required', 'date_format:Y-m-d'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'integer', 'min:1', 'max:'.ReimbursementService::MAX_ITEM_AMOUNT],
            'items.*.receipts' => ['required', 'array', 'min:1', 'max:3'],
            'items.*.receipts.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }
}
