<?php

namespace App\Models;

use App\Enums\HrLetterType;
use Database\Factories\HrLetterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Surat HR yang diterbitkan: SP 1-3, surat keterangan kerja, atau paklaring. Surat tidak dihapus, hanya dibatalkan.
 */
#[Fillable([
    'number', 'type', 'employee_id', 'employee_position', 'employee_department', 'issued_on', 'valid_until',
    'subject', 'details', 'reference', 'signer_employee_id', 'created_by_user_id', 'voided_at', 'void_reason',
])]
class HrLetter extends Model
{
    /** @use HasFactory<HrLetterFactory> */
    use HasFactory;

    /** SP berlaku paling lama 6 bulan (PP 35/2021 Pasal 52), kecuali peraturan perusahaan mengatur lain. */
    public const WARNING_VALID_MONTHS = 6;

    protected function casts(): array
    {
        return [
            'type' => HrLetterType::class,
            'issued_on' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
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
     * @return BelongsTo<Employee, $this>
     */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'signer_employee_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * SP yang belum dibatalkan dan masih dalam masa berlaku.
     *
     * @param  Builder<HrLetter>  $query
     */
    public function scopeActiveWarnings(Builder $query): void
    {
        $query->whereIn('type', [HrLetterType::Warning1, HrLetterType::Warning2, HrLetterType::Warning3])
            ->whereNull('voided_at')
            ->whereDate('valid_until', '>=', now()->toDateString());
    }

    public function isActiveWarning(): bool
    {
        return $this->type->isWarning() && $this->voided_at === null && $this->valid_until?->gte(now()->startOfDay());
    }
}
