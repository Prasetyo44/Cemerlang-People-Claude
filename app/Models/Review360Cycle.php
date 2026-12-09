<?php

namespace App\Models;

use App\Enums\Review360Status;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Satu putaran penilaian 360 derajat yang dijalankan HRD. Bobot, minimal penilai, dan pertanyaan disalin dari
 * Aturan Penilaian 360 saat putaran dibuat.
 *
 * @property array<string, float|int> $weights
 * @property list<string> $questions
 */
#[Fillable(['name', 'deadline', 'status', 'weights', 'min_raters', 'questions', 'created_by', 'opened_at', 'closed_at', 'published_at'])]
class Review360Cycle extends Model
{
    protected function casts(): array
    {
        return [
            'deadline' => 'immutable_date',
            'status' => Review360Status::class,
            'weights' => 'array',
            'questions' => 'array',
            'min_raters' => 'integer',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<Review360Participant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(Review360Participant::class);
    }

    /**
     * @return HasManyThrough<Review360Rater, Review360Participant, $this>
     */
    public function raters(): HasManyThrough
    {
        return $this->hasManyThrough(Review360Rater::class, Review360Participant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function acceptsAnswers(): bool
    {
        return $this->status === Review360Status::Open;
    }
}
