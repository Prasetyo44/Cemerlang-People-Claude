<?php

namespace App\Services;

use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Exceptions\BusinessRuleException;
use App\Models\CustomerVisit;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Mencatat kunjungan customer dari HP: foto harus baru diambil di lokasi, GPS akurat, dan bukan lokasi palsu.
 */
class CustomerVisitService
{
    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * Batas akurasi GPS foto kunjungan, diatur HRD di menu Pengaturan Umum.
     */
    public static function maxAccuracyMeters(): int
    {
        return (int) Setting::get('visit.max_accuracy_m');
    }

    /**
     * Umur maksimal foto kunjungan sejak diambil, diatur HRD di menu Pengaturan Umum.
     */
    public static function maxPhotoAgeMinutes(): int
    {
        return (int) Setting::get('visit.max_photo_age_minutes');
    }

    /**
     * @param  array{category: string, activities?: list<string>|null, customer_name: string, address: string, contact_person?: string|null, store_code?: string|null, reference_no?: string|null, outcome: string, notes: string, next_action?: string|null, follow_up_on?: string|null, latitude: float, longitude: float, accuracy_m: int, is_mock: bool, captured_at: string}  $data
     */
    public function record(Employee $employee, User $actor, array $data, UploadedFile $photo, ?string $deviceId): CustomerVisit
    {
        if (! $employee->is_active) {
            throw new BusinessRuleException('Data karyawan Anda sudah tidak aktif. Hubungi HRD.');
        }

        if ($data['is_mock']) {
            throw new BusinessRuleException('Terdeteksi aplikasi lokasi palsu (fake GPS). Matikan aplikasi tersebut lalu ambil ulang foto.');
        }

        $maxAccuracy = self::maxAccuracyMeters();
        $maxPhotoAge = self::maxPhotoAgeMinutes();

        if ($data['accuracy_m'] > $maxAccuracy) {
            throw new BusinessRuleException('Sinyal GPS belum akurat (lebih dari '.$maxAccuracy.' meter). Tunggu sebentar di tempat terbuka lalu ambil ulang foto.');
        }

        $capturedAt = CarbonImmutable::parse($data['captured_at'])->setTimezone(config('app.timezone'));
        $now = CarbonImmutable::now();

        if ($capturedAt->greaterThan($now->addMinute()) || $capturedAt->lessThan($now->subMinutes($maxPhotoAge))) {
            throw new BusinessRuleException('Foto kunjungan sudah lebih dari '.$maxPhotoAge.' menit atau jam HP tidak sesuai. Ambil ulang foto di lokasi.');
        }

        $category = VisitCategory::from($data['category']);
        $activities = array_values(array_unique($data['activities'] ?? []));

        if ($category === VisitCategory::SalesRetail && $activities === []) {
            throw new BusinessRuleException('Pilih minimal satu kegiatan Sales Retail.');
        }

        if ($category !== VisitCategory::SalesRetail && $activities !== []) {
            throw new BusinessRuleException('Kegiatan Sales Retail tidak berlaku untuk kunjungan teknisi/umum.');
        }

        return DB::transaction(function () use ($employee, $actor, $data, $photo, $deviceId, $category, $activities, $capturedAt): CustomerVisit {
            $visit = CustomerVisit::create([
                'employee_id' => $employee->id,
                'category' => $category,
                'activities' => array_map(fn (string $activity): VisitActivity => VisitActivity::from($activity), $activities),
                'customer_name' => trim($data['customer_name']),
                'address' => trim($data['address']),
                'contact_person' => self::blankToNull($data['contact_person'] ?? null),
                'store_code' => self::blankToNull($data['store_code'] ?? null),
                'reference_no' => self::blankToNull($data['reference_no'] ?? null),
                'outcome' => $data['outcome'],
                'notes' => trim($data['notes']),
                'next_action' => self::blankToNull($data['next_action'] ?? null),
                'follow_up_on' => $data['follow_up_on'] ?? null,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'accuracy_m' => $data['accuracy_m'],
                'captured_at' => $capturedAt,
                'device_id' => $deviceId,
                'created_by_user_id' => $actor->id,
            ]);

            $this->attachments->store($visit, $photo, $actor);

            return $visit;
        });
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
