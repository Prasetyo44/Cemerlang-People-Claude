<?php

namespace App\Models;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Kontrak kerja digital. Isi kontrak dikunci saat Direksi menandatangani, lalu karyawan menandatangani dari HP atau web.
 * Nominal upah hanya terlihat oleh Direksi dan karyawan yang bersangkutan.
 */
#[Fillable([
    'code', 'employee_id', 'type', 'status', 'position_name', 'department_name', 'work_location', 'start_date', 'end_date',
    'probation_months', 'extra_terms', 'wage_amount', 'wage_period', 'body', 'body_hash',
    'company_signer_user_id', 'company_signer_name', 'company_signer_title', 'company_signature_path', 'company_signed_at', 'company_signed_ip',
    'employee_signature_path', 'employee_signed_at', 'employee_signed_ip', 'employee_signed_device',
    'cancelled_at', 'cancel_reason', 'created_by_user_id',
])]
class EmploymentContract extends Model
{
    public const WAGE_PLACEHOLDER = '{upah}';

    /**
     * @var list<string>
     */
    protected $hidden = ['wage_amount'];

    protected function casts(): array
    {
        return [
            'type' => ContractType::class,
            'status' => ContractStatus::class,
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'probation_months' => 'integer',
            'wage_amount' => 'integer',
            'company_signed_at' => 'immutable_datetime',
            'employee_signed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user?->employee !== null && $user->employee->id === $this->employee_id;
    }

    /**
     * Upah hanya untuk Direksi dan karyawan pemilik kontrak (HRD dan Tim IT tidak melihat nominal gaji).
     */
    public function canSeeWage(?User $user): bool
    {
        return $user !== null && ($user->hasRole(User::ROLE_DIRECTOR) || $this->isOwnedBy($user));
    }

    public function wageText(?User $viewer): string
    {
        if ($this->wage_amount === null) {
            return '(diisi Direksi saat menandatangani)';
        }

        if (! $this->canSeeWage($viewer)) {
            return '(dirahasiakan, hanya terlihat oleh Direksi dan karyawan)';
        }

        return 'Rp'.number_format($this->wage_amount, 0, ',', '.').' per '.($this->wage_period === 'hari' ? 'hari kerja' : 'bulan');
    }

    /**
     * Isi kontrak untuk orang yang sedang melihat: upah disamarkan bila ia tidak berhak melihatnya.
     */
    public function bodyFor(?User $viewer): string
    {
        return str_replace(self::WAGE_PLACEHOLDER, $this->wageText($viewer), (string) $this->body);
    }

    /**
     * Sidik isi kontrak lengkap (termasuk upah). Berubah satu huruf saja, sidiknya berbeda.
     */
    public function computeHash(): string
    {
        return hash('sha256', str_replace(self::WAGE_PLACEHOLDER, (string) $this->wage_amount.'/'.$this->wage_period, (string) $this->body));
    }

    public function signatureDataUri(string $party): ?string
    {
        $path = $party === 'company' ? $this->company_signature_path : $this->employee_signature_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }
}
