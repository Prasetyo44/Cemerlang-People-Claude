<?php

namespace App\Models;

use App\Enums\KpiPeriodType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rancangan KPI per departemen (atau semua departemen): daftar indikator dengan bobot total 100%.
 */
#[Fillable(['name', 'department_id', 'period_type', 'is_active'])]
class KpiTemplate extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'period_type' => KpiPeriodType::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<KpiMetric, $this>
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(KpiMetric::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * @return HasMany<PerformanceReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class);
    }
}
