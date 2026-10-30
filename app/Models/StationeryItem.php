<?php

namespace App\Models;

use Database\Factories\StationeryItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barang ATK di katalog satu gudang/cabang. Stok hanya berubah lewat StationeryService supaya setiap
 * perubahan tercatat di kartu stok (stationery_movements).
 */
#[Fillable(['code', 'name', 'specification', 'category', 'unit', 'branch_id', 'minimum_stock', 'is_active'])]
class StationeryItem extends Model
{
    /** @use HasFactory<StationeryItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'stock' => 'integer',
            'minimum_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<StationeryMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StationeryMovement::class);
    }

    public function isLow(): bool
    {
        return $this->minimum_stock > 0 && $this->stock <= $this->minimum_stock;
    }
}
