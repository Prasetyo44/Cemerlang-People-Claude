<?php

namespace App\Services;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\EmploymentType;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\EmploymentContracts\EmploymentContractResource;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ActivityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Kontrak kerja digital: HRD membuat dari template → Direksi mengisi upah dan menandatangani sebagai perusahaan →
 * karyawan membaca dan menandatangani dengan jari di HP (atau di web). Isi kontrak dikunci saat Direksi menandatangani
 * dan diberi sidik (hash) agar perubahan sekecil apa pun ketahuan.
 */
class EmploymentContractService
{
    /**
     * Isian yang bisa dipakai di template kontrak.
     *
     * @var array<string, string>
     */
    public const PLACEHOLDERS = [
        '{tanggal_kontrak}' => 'Tanggal Direksi menandatangani',
        '{perusahaan}' => 'Nama perusahaan',
        '{alamat_perusahaan}' => 'Alamat perusahaan',
        '{penanda_tangan}' => 'Nama Direksi yang menandatangani',
        '{jabatan_penanda_tangan}' => 'Jabatan Direksi yang menandatangani',
        '{nama}' => 'Nama karyawan',
        '{nik}' => 'Nomor induk karyawan',
        '{tanggal_lahir}' => 'Tanggal lahir karyawan',
        '{alamat_karyawan}' => 'Alamat karyawan (dari Biodata)',
        '{jabatan}' => 'Jabatan',
        '{departemen}' => 'Departemen',
        '{lokasi}' => 'Lokasi kerja',
        '{mulai}' => 'Tanggal mulai',
        '{selesai}' => 'Tanggal selesai (PKWT)',
        '{lama_kontrak}' => 'Lama kontrak, misalnya 12 bulan',
        '{masa_percobaan}' => 'Kalimat masa percobaan (PKWTT)',
        '{upah}' => 'Upah (hanya terlihat Direksi dan karyawan)',
        '{ketentuan_tambahan}' => 'Ketentuan tambahan kontrak ini',
    ];

    public const MAX_PROBATION_MONTHS = 3;

    public static function canManage(?User $user): bool
    {
        return $user !== null && $user->isHrd();
    }

    public static function canSignForCompany(?User $user, EmploymentContract $contract): bool
    {
        return $user !== null && $user->hasRole(User::ROLE_DIRECTOR) && $contract->status === ContractStatus::AwaitingCompany && ! $contract->isOwnedBy($user);
    }

    public static function canSignAsEmployee(?User $user, EmploymentContract $contract): bool
    {
        return $contract->status === ContractStatus::AwaitingEmployee && $contract->isOwnedBy($user);
    }

    /**
     * @param  array{employee_id: int|string, type: ContractType|string, start_date: string, end_date?: string|null, probation_months?: int|string|null, work_location?: string|null, extra_terms?: string|null}  $data
     */
    public function create(array $data, User $actor): EmploymentContract
    {
        $this->ensure(self::canManage($actor), 'Kontrak kerja dibuat oleh HRD.');
        $employee = Employee::query()->with(['position', 'department', 'branch'])->findOrFail($data['employee_id']);
        $this->ensure($employee->is_active, 'Kontrak hanya untuk karyawan aktif.');

        return DB::transaction(fn (): EmploymentContract => EmploymentContract::query()->create([
            ...$this->terms($data),
            'code' => DocumentNumbering::next('kontrak_kerja', EmploymentContract::query()),
            'employee_id' => $employee->id,
            'status' => ContractStatus::Draft,
            'position_name' => $employee->position?->name,
            'department_name' => $employee->department?->name,
            'created_by_user_id' => $actor->id,
        ]));
    }

    /**
     * @param  array{type: ContractType|string, start_date: string, end_date?: string|null, probation_months?: int|string|null, work_location?: string|null, extra_terms?: string|null}  $data
     */
    public function update(EmploymentContract $contract, array $data, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Kontrak kerja diubah oleh HRD.');
        $this->ensure($contract->status === ContractStatus::Draft, 'Hanya kontrak draft yang bisa diubah. Batalkan dan buat baru bila perlu.');

        $contract->update($this->terms($data));
    }

    public function submit(EmploymentContract $contract, User $actor): void
    {
        $this->ensure(self::canManage($actor), 'Kontrak dikirim oleh HRD.');
        $this->ensure($contract->status === ContractStatus::Draft, 'Kontrak ini sudah dikirim.');

        $contract->update(['status' => ContractStatus::AwaitingCompany]);

        $this->notify(
            User::role(User::ROLE_DIRECTOR)->where('is_active', true)->get()->reject(fn (User $user): bool => $contract->isOwnedBy($user)),
            "Kontrak kerja perlu tanda tangan Direksi: {$contract->employee->name}",
            "{$contract->type->getLabel()} mulai {$contract->start_date->translatedFormat('j M Y')}. Isi upah lalu tanda tangani.",
            $contract,
        );
    }

    /**
     * Upah yang disarankan dari Data Gaji: gaji pokok + tunjangan tetap per bulan, atau upah harian untuk Harian Lepas.
     *
     * @return array{amount: int|null, period: string}
     */
    public function suggestedWage(EmploymentContract $contract): array
    {
        $profile = $contract->employee->payrollProfile;

        if ($contract->employee->employment_type === EmploymentType::DailyWorker) {
            return ['amount' => $profile?->daily_wage ?: (int) Setting::get('daily_worker.default_wage'), 'period' => 'hari'];
        }

        return ['amount' => $profile !== null ? (int) $profile->base_salary + (int) $profile->fixed_allowance : null, 'period' => 'bulan'];
    }

    /**
     * Direksi mengisi upah dan menandatangani atas nama perusahaan. Isi kontrak dikunci sejak saat ini.
     */
    public function signAsCompany(EmploymentContract $contract, User $actor, int $wageAmount, string $wagePeriod, string|UploadedFile $signature, ?string $ip, string $signerTitle): void
    {
        $this->ensure(self::canSignForCompany($actor, $contract), 'Kontrak ini ditandatangani Direksi lain (bukan Direksi yang menjadi pihak kontrak).');
        $this->ensure($wageAmount > 0, 'Isi upah.');
        $this->ensure(in_array($wagePeriod, ['bulan', 'hari'], true), 'Pilih upah per bulan atau per hari.');

        $png = $this->signaturePng($signature);
        $signedAt = now();
        $signerName = $actor->employee?->name ?? $actor->name;
        $title = trim($signerTitle) !== '' ? trim($signerTitle) : ($actor->employee?->position?->name ?? 'Direksi');

        DB::transaction(function () use ($contract, $actor, $wageAmount, $wagePeriod, $png, $signedAt, $signerName, $title, $ip): void {
            $contract->forceFill(['wage_amount' => $wageAmount, 'wage_period' => $wagePeriod]);
            $contract->fill([
                'body' => $this->render($contract, $signerName, $title, CarbonImmutable::parse($signedAt)),
                'company_signer_user_id' => $actor->id,
                'company_signer_name' => $signerName,
                'company_signer_title' => $title,
                'company_signature_path' => $this->storeSignature($png),
                'company_signed_at' => $signedAt,
                'company_signed_ip' => $ip,
                'status' => ContractStatus::AwaitingEmployee,
            ]);
            $contract->body_hash = $contract->computeHash();
            $contract->save();
        });

        if ($contract->employee->user !== null) {
            $this->notify(
                collect([$contract->employee->user]),
                'Kontrak kerja Anda siap ditandatangani',
                'Baca isi kontrak, lalu tanda tangani dengan jari di aplikasi HP atau di website.',
                $contract,
            );
        }
    }

    /**
     * Karyawan menandatangani setelah membaca. Data karyawan (status kerja, akhir kontrak) ikut diperbarui.
     */
    public function signAsEmployee(EmploymentContract $contract, User $actor, bool $agreed, string|UploadedFile $signature, ?string $ip, ?string $device): void
    {
        $this->ensure(self::canSignAsEmployee($actor, $contract), 'Kontrak ini bukan milik Anda atau belum siap ditandatangani.');
        $this->ensure($agreed, 'Centang pernyataan bahwa Anda sudah membaca dan menyetujui isi kontrak.');
        $this->ensure($contract->body_hash === $contract->computeHash(), 'Isi kontrak tidak cocok dengan yang ditandatangani Direksi. Hubungi HRD.');

        $png = $this->signaturePng($signature);

        DB::transaction(function () use ($contract, $png, $ip, $device): void {
            $contract->update([
                'employee_signature_path' => $this->storeSignature($png),
                'employee_signed_at' => now(),
                'employee_signed_ip' => $ip,
                'employee_signed_device' => $device !== null ? mb_substr($device, 0, 255) : null,
                'status' => ContractStatus::Signed,
            ]);

            $employee = $contract->employee;

            if ($contract->type === ContractType::Fixed) {
                $employee->update([
                    'employment_type' => $employee->employment_type === EmploymentType::DailyWorker ? EmploymentType::DailyWorker : EmploymentType::Contract,
                    'contract_end_date' => $contract->end_date,
                ]);
            } else {
                $employee->update([
                    'employment_type' => EmploymentType::Permanent,
                    'contract_end_date' => null,
                    'probation_end_date' => $contract->probation_months > 0 ? $contract->start_date->addMonthsNoOverflow($contract->probation_months)->subDay() : $employee->probation_end_date,
                ]);
            }
        });

        $this->notify(
            User::role([User::ROLE_HRD])->where('is_active', true)->get()->push(User::query()->find($contract->company_signer_user_id))->filter()->unique('id'),
            "Kontrak {$contract->code} sudah ditandatangani {$contract->employee->name}",
            'Kontrak lengkap dan bisa dicetak atau disimpan sebagai PDF.',
            $contract,
            'success',
        );
    }

    public function cancel(EmploymentContract $contract, User $actor, string $reason): void
    {
        $this->ensure(self::canManage($actor), 'Kontrak dibatalkan oleh HRD.');
        $this->ensure(! in_array($contract->status, [ContractStatus::Signed, ContractStatus::Cancelled], true), 'Kontrak yang sudah ditandatangani kedua pihak tidak bisa dibatalkan. Buat surat atau kontrak baru.');
        $this->ensure(mb_strlen(trim($reason)) >= 5, 'Tuliskan alasan pembatalan.');

        $contract->update(['status' => ContractStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => trim($reason)]);
    }

    /**
     * Isi kontrak dari template. Upah dibiarkan sebagai {upah} dan diisi saat ditampilkan sesuai hak orang yang melihat.
     */
    public function render(EmploymentContract $contract, ?string $signerName = null, ?string $signerTitle = null, ?CarbonImmutable $signedOn = null): string
    {
        $employee = $contract->employee->loadMissing(['biodata', 'branch']);
        $date = fn (?CarbonImmutable $value): string => $value?->translatedFormat('j F Y') ?? '-';
        $months = $contract->end_date !== null ? max(1, (int) round($contract->start_date->diffInMonths($contract->end_date->addDay()))) : 0;
        $address = $employee->biodata?->domicile_address ?: $employee->biodata?->ktp_address;

        $values = [
            '{tanggal_kontrak}' => $signedOn !== null ? $signedOn->translatedFormat('l, j F Y') : '(tanggal Direksi menandatangani)',
            '{perusahaan}' => (string) Setting::get('company.name'),
            '{alamat_perusahaan}' => filled(Setting::get('company.address')) ? (string) Setting::get('company.address') : (string) Setting::get('company.city'),
            '{penanda_tangan}' => $signerName ?? '(nama Direksi)',
            '{jabatan_penanda_tangan}' => $signerTitle ?? '(jabatan Direksi)',
            '{nama}' => $employee->name,
            '{nik}' => $employee->nik,
            '{tanggal_lahir}' => $employee->birth_date !== null ? $date($employee->birth_date) : '(sesuai Biodata karyawan)',
            '{alamat_karyawan}' => filled($address) ? (string) $address : '(sesuai Biodata karyawan)',
            '{jabatan}' => $contract->position_name ?: 'Karyawan',
            '{departemen}' => $contract->department_name ?: '-',
            '{lokasi}' => $contract->work_location ?: ($employee->branch?->name ?? (string) Setting::get('company.city')),
            '{mulai}' => $date($contract->start_date),
            '{selesai}' => $date($contract->end_date),
            '{lama_kontrak}' => $months.' bulan',
            '{masa_percobaan}' => $contract->probation_months > 0
                ? "Masa percobaan berlaku {$contract->probation_months} bulan, sampai {$date($contract->start_date->addMonthsNoOverflow($contract->probation_months)->subDay())}. Selama masa percobaan upah tidak lebih rendah dari upah minimum."
                : 'Tidak ada masa percobaan.',
            '{ketentuan_tambahan}' => filled($contract->extra_terms) ? (string) $contract->extra_terms : 'Tidak ada.',
        ];

        $template = (string) Setting::get($contract->type === ContractType::Fixed ? 'contracts.template_pkwt' : 'contracts.template_pkwtt');

        return strtr($template, $values);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function terms(array $data): array
    {
        $type = $data['type'] instanceof ContractType ? $data['type'] : ContractType::from((string) $data['type']);
        $start = CarbonImmutable::parse($data['start_date']);
        $end = filled($data['end_date'] ?? null) ? CarbonImmutable::parse($data['end_date']) : null;
        $probation = (int) ($data['probation_months'] ?? 0);

        if ($type === ContractType::Fixed) {
            $maxMonths = (int) Setting::get('contracts.max_pkwt_months');
            $this->ensure($end !== null && $end->isAfter($start), 'Isi tanggal selesai kontrak, setelah tanggal mulai.');
            $this->ensure(! $end->isAfter($start->addMonthsNoOverflow($maxMonths)->subDay()), "Satu kontrak PKWT paling lama {$maxMonths} bulan.");
            $probation = 0;
        } else {
            $end = null;
            $this->ensure($probation >= 0 && $probation <= self::MAX_PROBATION_MONTHS, 'Masa percobaan paling lama '.self::MAX_PROBATION_MONTHS.' bulan.');
        }

        return [
            'type' => $type,
            'start_date' => $start->toDateString(),
            'end_date' => $end?->toDateString(),
            'probation_months' => $probation,
            'work_location' => filled($data['work_location'] ?? null) ? trim((string) $data['work_location']) : null,
            'extra_terms' => filled($data['extra_terms'] ?? null) ? trim((string) $data['extra_terms']) : null,
        ];
    }

    /**
     * Tanda tangan dari HP (file PNG) atau dari web (data URL PNG dari kotak tanda tangan).
     */
    private function signaturePng(string|UploadedFile $signature): string
    {
        $png = $signature instanceof UploadedFile
            ? (string) file_get_contents($signature->getRealPath())
            : (string) base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $signature), true);

        $this->ensure(str_starts_with($png, "\x89PNG") && strlen($png) > 200 && strlen($png) < 2_000_000, 'Tanda tangan belum diisi. Tanda tangani di kotak yang tersedia.');

        return $png;
    }

    private function storeSignature(string $png): string
    {
        $path = 'tanda-tangan/kontrak/'.now()->format('Y/m').'/'.bin2hex(random_bytes(16)).'.png';
        Storage::disk('local')->put($path, $png);

        return $path;
    }

    /**
     * @param  iterable<User>  $users
     */
    private function notify(iterable $users, string $title, string $body, EmploymentContract $contract, string $status = 'info'): void
    {
        Notification::send(collect($users)->all(), new ActivityNotice(
            $title,
            $body,
            EmploymentContractResource::getUrl('view', ['record' => $contract]),
            'heroicon-o-document-check',
            $status,
        ));
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
