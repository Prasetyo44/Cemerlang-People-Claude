<?php

namespace App\Http\Requests\Api;

use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Enums\VisitOutcome;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kirim sebagai multipart dengan satu foto kamera (JPG, maks 2 MB) di field "photo".
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(VisitCategory::class)],
            'activities' => ['nullable', 'array', 'max:'.count(VisitActivity::cases())],
            'activities.*' => ['distinct', Rule::enum(VisitActivity::class)],
            'customer_name' => ['required', 'string', 'min:2', 'max:150'],
            'address' => ['required', 'string', 'min:3', 'max:500'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'store_code' => ['nullable', 'string', 'max:100'],
            'reference_no' => ['nullable', 'string', 'max:150'],
            'outcome' => ['required', Rule::enum(VisitOutcome::class)],
            'notes' => ['required', 'string', 'min:3', 'max:2000'],
            'next_action' => ['nullable', 'string', 'max:1000'],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['required', 'integer', 'min:1', 'max:10000'],
            'is_mock' => ['required', 'boolean'],
            'captured_at' => ['required', 'date'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'category' => 'kelompok kunjungan',
            'activities.*' => 'kegiatan',
            'customer_name' => 'nama toko/customer',
            'address' => 'alamat',
            'outcome' => 'hasil kunjungan',
            'notes' => 'catatan hasil kunjungan',
            'follow_up_on' => 'tanggal tindak lanjut',
            'photo' => 'foto kunjungan',
        ];
    }
}
