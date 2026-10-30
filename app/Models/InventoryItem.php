<?php

namespace App\Models;

use App\Enums\InventoryCategory;
use App\Enums\InventoryCondition;
use App\Enums\InventoryStatus;
use App\Enums\LoanStatus;
use Database\Factories\InventoryItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Barang inventaris milik satu departemen. Setiap perubahan tercatat di riwayat (activity log).
 * Barang bernomor seri dicatat satu unit per baris; barang sejenis tanpa nomor seri boleh lebih dari satu.
 */
#[Fillable([
    'code', 'name', 'department_id', 'category', 'brand', 'model', 'serial_number', 'quantity', 'unit', 'location', 'custodian',
    'condition', 'status', 'acquired_on', 'unit_cost', 'vendor', 'warranty_until', 'verified_on', 'verified_quantity', 'notes',
    'created_by_user_id',
])]
class InventoryItem extends Model
{
    /** @use HasFactory<InventoryItemFactory> */
    use HasFactory, LogsActivity;

    protected static function booted(): void
    {
        static::creating(function (InventoryItem $item): void {
            if (blank($item->code)) {
                $last = (string) static::query()->where('code', 'like', 'INV-%')->orderByDesc('code')->value('code');
                $item->code = 'INV-'.str_pad((string) (((int) substr($last, 4)) + 1), 6, '0', STR_PAD_LEFT);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'category' => InventoryCategory::class,
            'condition' => InventoryCondition::class,
            'status' => InventoryStatus::class,
            'quantity' => 'integer',
            'unit_cost' => 'integer',
            'verified_quantity' => 'integer',
            'acquired_on' => 'immutable_date',
            'warranty_until' => 'immutable_date',
            'verified_on' => 'immutable_date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logExcept(['created_by_user_id'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<InventoryLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(InventoryLoan::class);
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Jumlah yang belum dipesan atau dipinjam.
     */
    public function availableQuantity(): int
    {
        return $this->quantity - (int) $this->loans()->whereIn('status', LoanStatus::reserving())->sum('quantity');
    }

    public function isLendable(): bool
    {
        return $this->condition === InventoryCondition::Good && ! in_array($this->status, [InventoryStatus::Archived, InventoryStatus::InRepair], true);
    }

    public function hasOpenLoans(): bool
    {
        return $this->loans()->whereIn('status', LoanStatus::open())->exists();
    }

    /**
     * @param  Builder<InventoryItem>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNot('status', InventoryStatus::Archived);
    }

    public function physicalDifference(): ?int
    {
        return $this->verified_quantity === null ? null : $this->verified_quantity - $this->quantity;
    }
}
