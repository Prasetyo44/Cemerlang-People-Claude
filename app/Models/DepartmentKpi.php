<?php

namespace App\Models;

use App\Enums\KpiDirection;
use App\Enums\KpiSource;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\DepartmentKpiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ukuran kinerja (KPI) satu departemen, misalnya "Omzet penjualan" untuk Sales atau "Produk reject" untuk Produksi.
 * Target dan realisasi per bulan ada di DepartmentKpiValue.
 */
#[Fillable(['department_id', 'name', 'unit', 'direction', 'source', 'weight', 'sort', 'description', 'is_active'])]
class DepartmentKpi extends Model
{
    /** @use HasFactory<DepartmentKpiFactory> */
    use HasFactory, RecordsChanges;

    protected function casts(): array
    {
        return [
            'direction' => KpiDirection::class,
            'source' => KpiSource::class,
            'weight' => 'integer',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    /**
     * @return HasMany<DepartmentKpiValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(DepartmentKpiValue::class);
    }
}
