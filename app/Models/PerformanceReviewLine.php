<?php

namespace App\Models;

use App\Enums\KpiDirection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan satu indikator saat penilaian dibuat, supaya perubahan rancangan KPI tidak mengubah penilaian lama.
 */
#[Fillable(['performance_review_id', 'name', 'weight', 'target', 'unit', 'direction', 'evidence_source', 'actual', 'score', 'evidence_note'])]
class PerformanceReviewLine extends Model
{
    protected function casts(): array
    {
        return [
            'direction' => KpiDirection::class,
            'weight' => 'float',
            'target' => 'float',
            'actual' => 'float',
            'score' => 'float',
        ];
    }

    /**
     * @return BelongsTo<PerformanceReview, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }
}
