<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal dan hasil satu tes (psikotes, tes praktik, dll.) atau satu wawancara kandidat.
 */
#[Fillable(['candidate_id', 'type', 'title', 'scheduled_at', 'assessor', 'score', 'result', 'notes', 'recorded_by_user_id', 'recorded_at'])]
class CandidateAssessment extends Model
{
    public const TYPE_TEST = 'tes';

    public const TYPE_INTERVIEW = 'wawancara';

    /**
     * @var array<string, string>
     */
    public const RESULTS = [
        'lulus' => 'Lulus',
        'dipertimbangkan' => 'Dipertimbangkan',
        'tidak_lulus' => 'Tidak lulus',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'score' => 'integer',
        ];
    }

    public function typeLabel(): string
    {
        return $this->type === self::TYPE_TEST ? 'Tes' : 'Wawancara';
    }

    public function resultLabel(): string
    {
        return self::RESULTS[$this->result] ?? 'Belum ada hasil';
    }

    public function hasResult(): bool
    {
        return $this->result !== null;
    }

    /**
     * @return BelongsTo<Candidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }
}
