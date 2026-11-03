<?php

namespace App\Models;

use App\Enums\SecurityHandoverStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Buku jaga satu giliran di satu lokasi: petugas jaga, kondisi barang inventaris pos, uraian kegiatan per jam,
 * lalu serah terima ke petugas berikutnya (Menyerahkan, Menerima, Mengetahui), seperti buku mutasi di pos.
 *
 * @property list<array{name: string, quantity: string, condition: string, note: ?string}> $items
 */
#[Fillable([
    'code', 'branch_id', 'shift_id', 'shift_name', 'work_date', 'starts_at', 'ends_at', 'status', 'items', 'summary',
    'created_by_user_id', 'handed_over_by_user_id', 'handed_over_at', 'received_by_user_id', 'received_at', 'receive_note',
    'acknowledged_by_user_id', 'acknowledged_at', 'previous_id',
])]
class SecurityHandover extends Model
{
    protected function casts(): array
    {
        return [
            'status' => SecurityHandoverStatus::class,
            'items' => 'array',
            'work_date' => 'immutable_date',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'handed_over_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class)->withTrashed();
    }

    /**
     * Petugas yang jaga pada giliran ini.
     *
     * @return BelongsToMany<SecurityGuard, $this>
     */
    public function guards(): BelongsToMany
    {
        return $this->belongsToMany(SecurityGuard::class, 'security_handover_guard')->orderBy('name');
    }

    /**
     * @return HasMany<SecurityHandoverEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(SecurityHandoverEntry::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * @return BelongsTo<SecurityHandover, $this>
     */
    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id');
    }

    /**
     * Buku jaga giliran berikutnya yang dibuka saat tugas ini diterima.
     *
     * @return HasOne<SecurityHandover, $this>
     */
    public function next(): HasOne
    {
        return $this->hasOne(self::class, 'previous_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handedOverBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_user_id');
    }

    public function isOpen(): bool
    {
        return $this->status === SecurityHandoverStatus::Open;
    }

    public function guardNames(): string
    {
        return $this->guards->pluck('name')->implode(', ');
    }

    /**
     * Barang yang kondisinya tidak baik, untuk ringkasan di daftar.
     */
    public function itemIssues(): int
    {
        return collect($this->items)->where('condition', '!=', 'baik')->count();
    }
}
