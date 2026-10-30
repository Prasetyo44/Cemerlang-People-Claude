<?php

namespace App\Models;

use App\Enums\KpiDirection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kpi_template_id', 'name', 'weight', 'target', 'unit', 'direction', 'evidence_source', 'sort'])]
class KpiMetric extends Model
{
    protected function casts(): array
    {
        return [
            'direction' => KpiDirection::class,
            'weight' => 'float',
            'target' => 'float',
        ];
    }

    /**
     * @return BelongsTo<KpiTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class, 'kpi_template_id');
    }
}
