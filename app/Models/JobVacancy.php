<?php

namespace App\Models;

use App\Enums\EmploymentType;
use Database\Factories\JobVacancyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lowongan kerja yang dibuka HRD. Lowongan yang dibuka tampil di halaman karir website dan bisa dilamar tanpa login.
 */
#[Fillable([
    'title', 'department_id', 'position_id', 'branch_id', 'employment_type', 'location', 'description', 'requirements',
    'quota', 'closes_on', 'is_open', 'created_by_user_id',
])]
class JobVacancy extends Model
{
    /** @use HasFactory<JobVacancyFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_open' => true,
        'quota' => 1,
    ];

    protected function casts(): array
    {
        return [
            'employment_type' => EmploymentType::class,
            'closes_on' => 'immutable_date',
            'is_open' => 'boolean',
            'quota' => 'integer',
        ];
    }

    /**
     * Lowongan yang masih bisa dilamar: dibuka dan belum lewat tanggal tutup.
     *
     * @param  Builder<JobVacancy>  $query
     */
    public function scopeAcceptingApplications(Builder $query): void
    {
        $query->where('is_open', true)
            ->where(fn (Builder $query) => $query->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()));
    }

    public function isAcceptingApplications(): bool
    {
        return $this->is_open && ($this->closes_on === null || ! $this->closes_on->isBefore(today()));
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<Candidate, $this>
     */
    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }
}
