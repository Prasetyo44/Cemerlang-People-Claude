<?php

namespace App\Models;

use App\Enums\PositionLevel;
use App\Models\Concerns\RecordsChanges;
use Database\Factories\PositionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'level', 'can_request_purchase', 'can_submit_overtime'])]
class Position extends Model
{
    /** @use HasFactory<PositionFactory> */
    use HasFactory, RecordsChanges, SoftDeletes;

    protected function casts(): array
    {
        return [
            'can_request_purchase' => 'boolean',
            'can_submit_overtime' => 'boolean',
            'level' => PositionLevel::class,
        ];
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
