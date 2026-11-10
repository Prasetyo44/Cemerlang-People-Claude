<?php

namespace App\Models;

use App\Models\Concerns\RecordsChanges;
use Database\Factories\AttendanceMachineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

#[Fillable(['branch_id', 'name', 'serial_number', 'ip_address', 'is_active'])]
#[Hidden(['api_key_hash'])]
class AttendanceMachine extends Model
{
    /** @use HasFactory<AttendanceMachineFactory> */
    use HasFactory, RecordsChanges;

    protected static function booted(): void
    {
        static::creating(function (AttendanceMachine $machine): void {
            $machine->api_key_hash ??= Hash::make(Str::random(48));
        });
    }

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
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
     * @return HasMany<AttendanceLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class);
    }

    /**
     * Membuat kunci rahasia baru untuk program penghubung. Kunci hanya ditampilkan sekali.
     */
    public function rotateApiKey(): string
    {
        $key = Str::random(48);
        $this->forceFill(['api_key_hash' => Hash::make($key)])->save();

        return $key;
    }

    public function acceptsApiKey(string $key): bool
    {
        return $this->is_active && Hash::check($key, $this->api_key_hash);
    }
}
