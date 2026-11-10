<?php

namespace App\Models;

use App\Models\Concerns\RecordsChanges;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Target dan realisasi satu KPI departemen untuk satu bulan (period = tanggal 1 bulan itu).
 */
#[Fillable(['department_kpi_id', 'period', 'target', 'actual', 'note', 'target_set_by_user_id', 'actual_filled_by_user_id', 'actual_filled_at'])]
class DepartmentKpiValue extends Model
{
    use RecordsChanges;

    protected function casts(): array
    {
        return [
            'period' => 'immutable_date',
            'target' => 'float',
            'actual' => 'float',
            'actual_filled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<DepartmentKpi, $this>
     */
    public function kpi(): BelongsTo
    {
        return $this->belongsTo(DepartmentKpi::class, 'department_kpi_id');
    }
}
