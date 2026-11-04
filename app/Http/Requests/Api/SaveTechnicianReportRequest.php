<?php

namespace App\Http\Requests\Api;

use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use App\Models\TechnicianReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isi laporan kunjungan teknisi dari aplikasi. Kirim sebagai multipart: foto pendukung di "photos[]" (JPG, opsional)
 * dan tanda tangan customer di "customer_signature" (PNG, opsional).
 */
class SaveTechnicianReportRequest extends FormRequest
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
        $form = TechnicianReportForm::tryFrom((string) $this->input('form')) ?? TechnicianReportForm::Paint;

        return [
            'form' => ['required', Rule::enum(TechnicianReportForm::class)],
            'visit_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'customer_name' => ['required', 'string', 'min:2', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'sales_name' => ['nullable', 'string', 'max:150'],
            'topic' => ['nullable', 'string', 'max:500'],
            'purposes' => ['required', 'array', 'min:1'],
            'purposes.*' => ['distinct', Rule::enum(TechnicianVisitPurpose::class)],
            ...$form->detailRules(),
            'report' => ['required', 'string', 'min:3', 'max:5000'],
            'conclusion' => ['nullable', 'string', 'max:3000'],
            'customer_signer_name' => ['nullable', 'string', 'max:150'],
            'customer_signature' => ['nullable', 'file', 'mimes:png', 'max:1024'],
            'remove_customer_signature' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.TechnicianReport::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg', 'max:2048'],
            'remove_photo_ids' => ['nullable', 'array'],
            'remove_photo_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'visit_date' => 'hari/tanggal',
            'customer_name' => 'customer',
            'purposes' => 'tujuan kunjungan',
            'report' => 'report',
            'conclusion' => 'kesimpulan',
            'customer_signature' => 'tanda tangan customer',
            'photos.*' => 'foto',
        ];
    }
}
