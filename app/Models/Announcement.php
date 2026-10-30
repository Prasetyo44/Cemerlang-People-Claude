<?php

namespace App\Models;

use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengumuman dari HRD. Bisa untuk semua karyawan atau dibatasi ke satu cabang dan/atau departemen.
 * Belum terbit selama published_at kosong atau di masa depan; tidak tampil lagi setelah expires_on lewat.
 */
#[Fillable(['title', 'body', 'branch_id', 'department_id', 'is_pinned', 'published_at', 'expires_on', 'created_by_user_id'])]
class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'published_at' => 'immutable_datetime',
            'expires_on' => 'immutable_date',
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
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lessThanOrEqualTo(now());
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lessThan(today());
    }

    public function isFor(?Employee $employee): bool
    {
        return ($this->branch_id === null || $this->branch_id === $employee?->branch_id)
            && ($this->department_id === null || $this->department_id === $employee?->department_id);
    }

    /**
     * Pengumuman yang sedang tayang untuk karyawan ini, yang disematkan lebih dulu lalu yang terbaru.
     *
     * @param  Builder<Announcement>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Employee $employee): void
    {
        $query->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->where(fn (Builder $query) => $query->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $employee?->branch_id))
            ->where(fn (Builder $query) => $query->whereNull('department_id')->orWhere('department_id', $employee?->department_id))
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at');
    }

    public function audienceLabel(): string
    {
        $parts = array_filter([$this->branch?->name, $this->department?->name]);

        return $parts === [] ? 'Semua karyawan' : implode(' · ', $parts);
    }
}
