<?php

namespace App\Services;

use App\Enums\BiodataStatus;
use App\Exceptions\BusinessRuleException;
use App\Filament\Pages\MyBiodata;
use App\Filament\Resources\EmployeeBiodata\EmployeeBiodataResource;
use App\Models\Employee;
use App\Models\EmployeeBiodata;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Pendaftaran akun mandiri dengan NIK dan biodata yang diisi karyawan sendiri, lalu diverifikasi HRD.
 * Akun hasil daftar sendiri hanya bisa membuka Biodata Saya sampai HRD memverifikasi.
 */
class EmployeeBiodataService
{
    /**
     * Akhiran email pengganti untuk karyawan yang tidak punya email. Domain .invalid tidak pernah menerima email.
     */
    public const PLACEHOLDER_EMAIL_DOMAIN = 'karyawan.cemerlang.invalid';

    public function __construct(private AttachmentStorage $attachments) {}

    /**
     * @return array<string, mixed>
     */
    public static function registrationRules(): array
    {
        return [
            'nik' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * Aturan isian biodata. Dipakai di web dan aplikasi HP.
     *
     * @return array<string, mixed>
     */
    public static function rules(bool $needsKtpPhoto): array
    {
        return [
            'ktp_number' => ['required', 'digits:16'],
            'birth_place' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before:today'],
            'gender' => ['required', Rule::in(array_keys(EmployeeBiodata::GENDERS))],
            'religion' => ['required', Rule::in(array_keys(EmployeeBiodata::RELIGIONS))],
            'marital_status' => ['required', Rule::in(array_keys(EmployeeBiodata::MARITAL_STATUSES))],
            'children_count' => ['required', 'integer', 'min:0', 'max:20'],
            'blood_type' => ['nullable', Rule::in(array_keys(EmployeeBiodata::BLOOD_TYPES))],
            'last_education' => ['required', Rule::in(array_keys(EmployeeBiodata::EDUCATIONS))],
            'phone' => ['required', 'string', 'min:8', 'max:30'],
            'ktp_address' => ['required', 'string', 'max:500'],
            'domicile_address' => ['required', 'string', 'max:500'],
            'emergency_name' => ['required', 'string', 'max:120'],
            'emergency_relation' => ['required', 'string', 'max:50'],
            'emergency_phone' => ['required', 'string', 'min:8', 'max:30'],
            'bank_account_number' => ['nullable', 'digits:10'],
            'bank_account_name' => ['nullable', 'required_with:bank_account_number', 'string', 'max:100'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'bpjs_health_number' => ['nullable', 'string', 'max:30'],
            'bpjs_employment_number' => ['nullable', 'string', 'max:30'],
            'ktp_photo' => [$needsKtpPhoto ? 'required' : 'nullable', 'image', 'max:5120'],
        ];
    }

    /**
     * Membuat akun untuk karyawan yang NIK-nya sudah terdaftar di HRD (sama dengan ID di mesin absen).
     *
     * @param  array{nik: string, phone: string, email?: string|null, password: string}  $data
     */
    public function register(array $data): User
    {
        $nik = trim($data['nik']);
        $employee = Employee::query()->where('nik', $nik)->where('is_active', true)->first();

        if ($employee === null) {
            throw new BusinessRuleException('NIK tidak ditemukan. Pastikan NIK sama dengan yang diberikan HRD.');
        }

        if ($employee->user_id !== null) {
            throw new BusinessRuleException('NIK ini sudah punya akun. Silakan masuk, atau hubungi HRD bila lupa kata sandi.');
        }

        $email = filled($data['email'] ?? null) ? strtolower(trim((string) $data['email'])) : null;

        if ($email !== null && User::query()->where('email', $email)->exists()) {
            throw new BusinessRuleException('Email ini sudah dipakai akun lain. Kosongkan saja atau pakai email lain.');
        }

        $user = DB::transaction(function () use ($employee, $email, $data): User {
            $user = User::query()->create([
                'name' => $employee->name,
                'email' => $email ?? strtolower(preg_replace('/[^A-Za-z0-9]/', '', $employee->nik).'@'.self::PLACEHOLDER_EMAIL_DOMAIN),
                'password' => Hash::make($data['password']),
                'is_active' => true,
                'self_registered_at' => now(),
            ]);
            $user->assignRole(User::ROLE_EMPLOYEE);

            $employee->update(['user_id' => $user->id, 'phone' => trim($data['phone']), 'email' => $employee->email ?? $email]);
            $employee->biodata()->firstOrCreate([], ['status' => BiodataStatus::Empty]);

            return $user;
        });

        $this->notifyHrd("{$employee->name} ({$employee->nik}) mendaftar akun", 'Karyawan sedang mengisi biodata. Verifikasi setelah biodata dikirim.', $employee);

        return $user;
    }

    /**
     * Karyawan mengirim biodatanya. Bisa diulang selama belum diverifikasi HRD.
     *
     * @param  array<string, mixed>  $data
     */
    public function submit(Employee $employee, array $data, ?UploadedFile $ktpPhoto, User $actor): EmployeeBiodata
    {
        $biodata = $employee->biodata()->firstOrCreate([], ['status' => BiodataStatus::Empty]);

        if (! $biodata->status->isEditableByEmployee()) {
            throw new BusinessRuleException('Biodata sudah diverifikasi HRD. Untuk mengubahnya, hubungi HRD.');
        }

        if ($ktpPhoto === null && $biodata->ktpPhoto === null) {
            throw new BusinessRuleException('Foto KTP wajib dilampirkan.');
        }

        DB::transaction(function () use ($employee, $biodata, $data, $ktpPhoto, $actor): void {
            $biodata->update([
                ...collect($data)->only(['ktp_number', 'birth_place', 'religion', 'marital_status', 'children_count', 'blood_type', 'last_education',
                    'ktp_address', 'domicile_address', 'emergency_name', 'emergency_relation', 'emergency_phone',
                    'bank_account_number', 'bank_account_name', 'npwp', 'bpjs_health_number', 'bpjs_employment_number'])->all(),
                'status' => BiodataStatus::Submitted,
                'submitted_at' => now(),
                'review_note' => null,
            ]);
            $employee->update(collect($data)->only(['gender', 'birth_date', 'phone'])->all());

            if ($ktpPhoto !== null) {
                $this->deleteAttachments($biodata);
                $this->attachments->store($biodata, $ktpPhoto, $actor, EmployeeBiodata::KTP_PHOTO_NAME);
            }
        });

        $this->notifyHrd("Biodata {$employee->name} menunggu verifikasi", $employee->user?->self_registered_at !== null ? 'Akun baru: menu karyawan terbuka setelah biodata diverifikasi.' : null, $employee);

        return $biodata->refresh();
    }

    public function verify(EmployeeBiodata $biodata, User $hrd): void
    {
        if ($biodata->status !== BiodataStatus::Submitted) {
            throw new BusinessRuleException('Hanya biodata yang sudah dikirim karyawan yang bisa diverifikasi.');
        }

        DB::transaction(function () use ($biodata, $hrd): void {
            $biodata->update(['status' => BiodataStatus::Verified, 'verified_at' => now(), 'verified_by_user_id' => $hrd->id, 'review_note' => null]);

            $profile = $biodata->employee->payrollProfile;

            if ($profile !== null) {
                $profile->update(array_filter([
                    'npwp' => $profile->npwp ?? $biodata->npwp,
                    'bank_account_number' => $profile->bank_account_number ?? $biodata->bank_account_number,
                    'bank_account_name' => $profile->bank_account_name ?? $biodata->bank_account_name,
                ], fn (?string $value): bool => $value !== null));
            }
        });

        $this->notifyEmployee($biodata, 'Biodata Anda sudah diverifikasi HRD', $biodata->employee->user?->self_registered_at !== null ? 'Akun Anda aktif. Semua menu sudah bisa dipakai.' : null, 'success');
    }

    public function requestRevision(EmployeeBiodata $biodata, User $hrd, string $note): void
    {
        if ($biodata->status !== BiodataStatus::Submitted) {
            throw new BusinessRuleException('Hanya biodata yang sudah dikirim karyawan yang bisa dikembalikan.');
        }

        $biodata->update(['status' => BiodataStatus::NeedsRevision, 'review_note' => $note]);
        $this->notifyEmployee($biodata, 'Biodata Anda perlu diperbaiki', $note, 'warning');
    }

    /**
     * Menolak pendaftaran mandiri, misalnya bukan karyawan yang bersangkutan. Akun dihapus dan NIK bisa didaftarkan lagi.
     */
    public function rejectRegistration(EmployeeBiodata $biodata): void
    {
        $user = $biodata->employee->user;

        if ($user === null || $user->self_registered_at === null || $biodata->status === BiodataStatus::Verified) {
            throw new BusinessRuleException('Hanya akun hasil daftar sendiri yang belum diverifikasi yang bisa ditolak.');
        }

        DB::transaction(function () use ($biodata, $user): void {
            $biodata->employee->update(['user_id' => null]);
            $this->deleteAttachments($biodata);
            $biodata->delete();
            $user->tokens()->delete();
            $user->device()->delete();
            $user->delete();
        });
    }

    private function deleteAttachments(EmployeeBiodata $biodata): void
    {
        foreach ($biodata->attachments as $attachment) {
            Storage::disk($attachment->disk)->delete($attachment->path);
            $attachment->delete();
        }

        $biodata->unsetRelation('ktpPhoto');
        $biodata->unsetRelation('attachments');
    }

    private function notifyHrd(string $title, ?string $body, Employee $employee): void
    {
        $recipients = User::role(User::ROLE_HRD)->where('is_active', true)->get();
        $biodata = $employee->biodata;

        Notification::send($recipients, new ActivityNotice(
            $title,
            $body,
            $biodata === null ? EmployeeBiodataResource::getUrl('index') : EmployeeBiodataResource::getUrl('view', ['record' => $biodata]),
            'heroicon-o-identification',
            'info',
        ));
    }

    private function notifyEmployee(EmployeeBiodata $biodata, string $title, ?string $body, string $status): void
    {
        $user = $biodata->employee->user;

        $user?->notify(new ActivityNotice($title, $body, MyBiodata::getUrl(), 'heroicon-o-identification', $status));
    }
}
