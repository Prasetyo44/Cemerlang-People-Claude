<?php

namespace App\Models;

use Database\Factories\PpeIssuanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan APD (alat pelindung diri) yang diberikan ke karyawan, dengan tanggal kapan perlu diganti.
 */
#[Fillable(['employee_id', 'item', 'size', 'quantity', 'issued_on', 'replace_on', 'notes', 'issued_by_user_id', 'replaced_at'])]
class PpeIssuance extends Model
{
    /** @use HasFactory<PpeIssuanceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'issued_on' => 'immutable_date',
            'replace_on' => 'immutable_date',
            'replaced_at' => 'immutable_datetime',
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function isDue(): bool
    {
        return $this->replaced_at === null && $this->replace_on !== null && ! $this->replace_on->isAfter(today());
    }
}
