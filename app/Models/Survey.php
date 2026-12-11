<?php

namespace App\Models;

use App\Enums\SurveyStatus;
use Database\Factories\SurveyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Survei anonim. questions = list of {text, type: skala|pilihan|teks, options: list<string>}.
 */
#[Fillable(['title', 'description', 'questions', 'department_ids', 'status', 'closes_on', 'created_by_user_id', 'opened_at', 'closed_at'])]
class Survey extends Model
{
    /** @use HasFactory<SurveyFactory> */
    use HasFactory;

    public const TYPE_SCALE = 'skala';

    public const TYPE_CHOICE = 'pilihan';

    public const TYPE_TEXT = 'teks';

    protected function casts(): array
    {
        return [
            'status' => SurveyStatus::class,
            'questions' => 'array',
            'department_ids' => 'array',
            'closes_on' => 'immutable_date',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<SurveyResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class);
    }

    /**
     * @return HasMany<SurveyParticipation, $this>
     */
    public function participations(): HasMany
    {
        return $this->hasMany(SurveyParticipation::class);
    }
}
