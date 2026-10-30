<?php

namespace App\Models;

use App\Enums\KpiPeriodType;
use App\Enums\PerformanceReviewStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penilaian kinerja satu karyawan untuk satu periode. Karyawan baru bisa melihatnya setelah diterbitkan.
 * Hasilnya tidak mengubah gaji atau payroll secara otomatis.
 */
#[Fillable([
    'employee_id', 'kpi_template_id', 'period_type', 'period_year', 'period_number', 'reviewer_user_id', 'status',
    'score', 'grade', 'strengths', 'improvements', 'published_at',
])]
class PerformanceReview extends Model
{
    /**
     * Indeks hasil: batas bawah skor untuk tiap huruf.
     *
     * @var array<string, array{min: int, label: string}>
     */
    public const GRADES = [
        'A' => ['min' => 110, 'label' => 'Melampaui target'],
        'B' => ['min' => 100, 'label' => 'Target tercapai'],
        'C' => ['min' => 85, 'label' => 'Mendekati target'],
        'D' => ['min' => 70, 'label' => 'Perlu perbaikan'],
        'E' => ['min' => 0, 'label' => 'Perlu pendampingan intensif'],
    ];

    protected function casts(): array
    {
        return [
            'period_type' => KpiPeriodType::class,
            'status' => PerformanceReviewStatus::class,
            'score' => 'float',
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<KpiTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(KpiTemplate::class, 'kpi_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }

    /**
     * @return HasMany<PerformanceReviewLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PerformanceReviewLine::class)->orderBy('id');
    }

    public function periodLabel(): string
    {
        return $this->period_type->periodLabel($this->period_year, $this->period_number);
    }

    public static function gradeFor(float $score): string
    {
        foreach (self::GRADES as $grade => $band) {
            if ($score >= $band['min']) {
                return $grade;
            }
        }

        return 'E';
    }

    public function gradeLabel(): ?string
    {
        return $this->grade === null ? null : $this->grade.' · '.self::GRADES[$this->grade]['label'];
    }
}
