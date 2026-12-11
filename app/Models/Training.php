<?php

namespace App\Models;

use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use Database\Factories\TrainingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pelatihan karyawan yang direncanakan HRD. Peserta, kehadiran, hasil, dan sertifikatnya ada di TrainingParticipant.
 */
#[Fillable(['title', 'type', 'provider', 'location', 'starts_on', 'ends_on', 'start_time', 'hours', 'certificate_valid_months', 'description', 'status', 'cancel_reason', 'created_by_user_id', 'completed_at', 'reminded_at'])]
class Training extends Model
{
    /** @use HasFactory<TrainingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => TrainingType::class,
            'status' => TrainingStatus::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'hours' => 'float',
            'certificate_valid_months' => 'integer',
            'completed_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<TrainingParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(TrainingParticipant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function dateLabel(): string
    {
        $start = $this->starts_on->translatedFormat('j M Y');

        return $this->ends_on->isSameDay($this->starts_on) ? $start : $start.' – '.$this->ends_on->translatedFormat('j M Y');
    }
}
