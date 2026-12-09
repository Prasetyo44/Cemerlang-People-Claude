<?php

namespace App\Models;

use App\Enums\Review360Relation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu penilai untuk satu karyawan. Jawaban per orang tidak pernah ditampilkan; yang tampil hanya rata-rata kelompok.
 *
 * @property array<int, int>|null $answers nomor pertanyaan => nilai 1–5
 */
#[Fillable(['review360_participant_id', 'rater_employee_id', 'relation', 'answers', 'strengths', 'improvements', 'submitted_at'])]
class Review360Rater extends Model
{
    protected $hidden = ['answers', 'strengths', 'improvements'];

    protected function casts(): array
    {
        return [
            'relation' => Review360Relation::class,
            'answers' => 'array',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Review360Participant, $this>
     */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Review360Participant::class, 'review360_participant_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function rater(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'rater_employee_id');
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    /**
     * Rata-rata nilai dari penilai ini, atau null bila belum mengisi.
     */
    public function average(): ?float
    {
        $answers = array_values((array) $this->answers);

        return $this->submitted_at === null || $answers === [] ? null : array_sum($answers) / count($answers);
    }
}
