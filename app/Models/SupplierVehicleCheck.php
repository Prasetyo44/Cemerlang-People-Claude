<?php

namespace App\Models;

use App\Enums\GateVehicleType;
use Database\Factories\SupplierVehicleCheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Kendaraan supplier yang datang mengantar barang, dicatat security di pos: jam masuk, nomor polisi, jenis kendaraan,
 * sopir, PT supplier, barang yang dikirim, lalu jam keluar.
 */
#[Fillable([
    'code', 'vehicle_plate', 'vehicle_type', 'driver_name', 'supplier_name', 'goods', 'delivery_note_number',
    'arrived_at', 'arrived_by_user_id', 'arrival_note', 'left_at', 'left_by_user_id', 'departure_note',
])]
class SupplierVehicleCheck extends Model
{
    /** @use HasFactory<SupplierVehicleCheckFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'vehicle_type' => GateVehicleType::class,
            'arrived_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<SupplierVehicleCheck>  $query
     */
    public function scopeInside(Builder $query): void
    {
        $query->whereNull('left_at');
    }

    public function isInside(): bool
    {
        return $this->left_at === null;
    }

    /**
     * Lama kendaraan di dalam area, misalnya "1 j 25 m".
     */
    public function durationLabel(): ?string
    {
        if ($this->left_at === null) {
            return null;
        }

        $minutes = (int) $this->arrived_at->diffInMinutes($this->left_at);

        return $minutes < 60 ? $minutes.' menit' : intdiv($minutes, 60).' j '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).' m';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function arrivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'arrived_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function leftBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'left_by_user_id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
