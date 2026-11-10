<?php

namespace App\Models;

use App\Models\Concerns\RecordsChanges;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Departemen atau bagian. Bagian (misal QC Tinta) memakai parent_id ke departemennya (Tinta).
 */
#[Fillable(['parent_id', 'code', 'name', 'is_active', 'can_request_purchase', 'is_sales_team'])]
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory, RecordsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'can_request_purchase' => 'boolean',
            'is_sales_team' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * ID departemen ini beserta semua induknya, dari yang paling dekat.
     *
     * @return list<int>
     */
    public function lineageIds(): array
    {
        $ids = [];
        $department = $this;

        while ($department !== null && ! in_array($department->id, $ids, true)) {
            $ids[] = $department->id;
            $department = $department->parent;
        }

        return $ids;
    }
}
