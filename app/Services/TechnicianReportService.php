<?php

namespace App\Services;

use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\TechnicianReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menyimpan laporan kunjungan teknisi dari HP maupun website. Laporan boleh diisi kapan saja dan di mana saja
 * (tidak memakai GPS), lalu dicetak dalam bentuk formulir kertas perusahaan.
 */
class TechnicianReportService
{
    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     */
    public function create(Employee $employee, User $actor, array $data, array $photos = [], ?UploadedFile $customerSignature = null): TechnicianReport
    {
        if (! $employee->is_active) {
            throw new BusinessRuleException('Data karyawan Anda sudah tidak aktif. Hubungi HRD.');
        }

        $this->guardPhotoCount(0, count($photos));

        return DB::transaction(function () use ($employee, $actor, $data, $photos, $customerSignature): TechnicianReport {
            $report = TechnicianReport::create([
                ...$this->attributes($data),
                'employee_id' => $employee->id,
                'created_by_user_id' => $actor->id,
            ]);

            $this->storeFiles($report, $actor, $photos, $customerSignature);

            return $report->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $photos
     * @param  list<int>  $removePhotoIds
     */
    public function update(TechnicianReport $report, User $actor, array $data, array $photos = [], array $removePhotoIds = [], ?UploadedFile $customerSignature = null): TechnicianReport
    {
        $keptPhotos = $report->attachments()->whereNotIn('id', $removePhotoIds)->count();
        $this->guardPhotoCount($keptPhotos, count($photos));

        return DB::transaction(function () use ($report, $actor, $data, $photos, $removePhotoIds, $customerSignature): TechnicianReport {
            $report->update($this->attributes($data));

            $report->attachments()->whereIn('id', $removePhotoIds)->get()->each(function ($attachment): void {
                Storage::disk($attachment->disk)->delete($attachment->path);
                $attachment->delete();
            });

            if (($data['remove_customer_signature'] ?? false) && $report->customer_signature_path !== null) {
                Storage::disk('local')->delete($report->customer_signature_path);
                $report->update(['customer_signature_path' => null, 'customer_signed_at' => null]);
            }

            $this->storeFiles($report, $actor, $photos, $customerSignature);

            return $report->refresh();
        });
    }

    public function delete(TechnicianReport $report): void
    {
        DB::transaction(function () use ($report): void {
            $report->attachments->each(function ($attachment): void {
                Storage::disk($attachment->disk)->delete($attachment->path);
                $attachment->delete();
            });

            if ($report->customer_signature_path !== null) {
                Storage::disk('local')->delete($report->customer_signature_path);
            }

            $report->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $form = $data['form'] instanceof TechnicianReportForm ? $data['form'] : TechnicianReportForm::from((string) $data['form']);
        $allowed = array_map(fn (TechnicianVisitPurpose $purpose): string => $purpose->value, $form->purposes());
        $purposes = collect($data['purposes'] ?? [])
            ->map(fn (mixed $purpose): string => $purpose instanceof TechnicianVisitPurpose ? $purpose->value : (string) $purpose)
            ->unique()
            ->values();

        if ($purposes->isEmpty()) {
            throw new BusinessRuleException('Centang minimal satu tujuan kunjungan.');
        }

        if ($purposes->diff($allowed)->isNotEmpty()) {
            throw new BusinessRuleException('Tujuan kunjungan tidak ada di formulir '.$form->getLabel().'.');
        }

        $text = fn (string $key): ?string => self::blankToNull($data[$key] ?? null);

        return [
            'form' => $form,
            'visit_date' => $data['visit_date'],
            'customer_name' => trim((string) $data['customer_name']),
            'contact_person' => $text('contact_person'),
            'address' => $form === TechnicianReportForm::Paint ? $text('address') : null,
            'phone' => $form === TechnicianReportForm::Paint ? $text('phone') : null,
            'sales_name' => $text('sales_name'),
            'topic' => $text('topic'),
            'purposes' => $purposes->map(fn (string $purpose): TechnicianVisitPurpose => TechnicianVisitPurpose::from($purpose))->all(),
            'details' => $form->cleanDetails(is_array($data['details'] ?? null) ? $data['details'] : []),
            'report' => trim((string) $data['report']),
            'conclusion' => $form->hasConclusion() ? $text('conclusion') : null,
            'customer_signer_name' => $text('customer_signer_name'),
        ];
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    private function storeFiles(TechnicianReport $report, User $actor, array $photos, ?UploadedFile $customerSignature): void
    {
        foreach ($photos as $photo) {
            $this->attachments->store($report, $photo, $actor, 'Foto laporan teknisi '.($report->attachments()->count() + 1));
        }

        if ($customerSignature !== null) {
            if ($report->customer_signature_path !== null) {
                Storage::disk('local')->delete($report->customer_signature_path);
            }

            $report->update([
                'customer_signature_path' => $customerSignature->store('tanda-tangan/'.now()->format('Y/m'), 'local'),
                'customer_signed_at' => now(),
            ]);
        }
    }

    private function guardPhotoCount(int $existing, int $new): void
    {
        if ($existing + $new > TechnicianReport::MAX_PHOTOS) {
            throw new BusinessRuleException('Foto pendukung paling banyak '.TechnicianReport::MAX_PHOTOS.'.');
        }
    }

    private static function blankToNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
