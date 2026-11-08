<?php

namespace App\Models;

use App\Models\Concerns\RecordsChanges;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['date', 'name', 'is_collective_leave', 'collective_leave_id'])]
class Holiday extends Model
{
    /** @use HasFactory<HolidayFactory> */
    use HasFactory, RecordsChanges;

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'is_collective_leave' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CollectiveLeave, $this>
     */
    public function collectiveLeave(): BelongsTo
    {
        return $this->belongsTo(CollectiveLeave::class);
    }
}
