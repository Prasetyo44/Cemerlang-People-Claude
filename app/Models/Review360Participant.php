<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Karyawan yang dinilai dalam satu putaran 360. Skor akhir (skala 1–5) disimpan saat putaran ditutup.
 */
#[Fillable(['review360_cycle_id', 'employee_id', 'score'])]
class Review360Participant extends Model
{
    protected function casts(): array
    {
        return ['score' => 'float'];
    }

    /**
     * @return BelongsTo<Review360Cycle, $this>
     */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Review360Cycle::class, 'review360_cycle_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<Review360Rater, $this>
     */
    public function raters(): HasMany
    {
        return $this->hasMany(Review360Rater::class);
    }
}
