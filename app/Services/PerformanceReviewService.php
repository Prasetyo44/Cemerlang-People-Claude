<?php

namespace App\Services;

use App\Enums\KpiDirection;
use App\Enums\PerformanceReviewStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\KpiTemplate;
use App\Models\PerformanceReview;
use App\Models\User;
use App\Notifications\PerformanceReviewPublished;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian kinerja berbasis rancangan KPI. Penilai adalah atasan karyawan (di jalur atasan mana pun) atau HRD,
 * tidak pernah diri sendiri. Skor tiap indikator dibatasi 120, total = jumlah skor × bobot.
 */
class PerformanceReviewService
{
    /**
     * @param  list<array{name: string, weight: float|int|string, target: float|int|string, unit: string, direction: KpiDirection|string, evidence_source: string}>  $metrics
     */
    public static function validateMetrics(array $metrics): ?string
    {
        if ($metrics === [] || count($metrics) > 20) {
            return 'Gunakan 1 sampai 20 indikator.';
        }

        foreach ($metrics as $metric) {
            $direction = $metric['direction'] instanceof KpiDirection ? $metric['direction'] : KpiDirection::tryFrom((string) $metric['direction']);

            if ($direction === null || (float) $metric['weight'] <= 0 || (float) $metric['target'] <= 0) {
                return 'Setiap indikator butuh arah penilaian, bobot, dan target lebih dari nol.';
            }

            if ($direction === KpiDirection::Rating && (float) $metric['target'] !== 4.0) {
                return 'Indikator skala perilaku memakai target 4 (memenuhi harapan).';
            }
        }

        $total = array_sum(array_map(fn (array $metric): float => (float) $metric['weight'], $metrics));

        return abs($total - 100) < 0.001 ? null : 'Total bobot harus tepat 100%, sekarang '.rtrim(rtrim(number_format($total, 2, ',', ''), '0'), ',').'%.';
    }

    /**
     * Atasan di jalur atasan karyawan atau HRD boleh menilai. Tidak ada yang menilai dirinya sendiri.
     */
    public static function canReview(User $user, Employee $employee): bool
    {
        $reviewer = $user->employee;

        if ($reviewer?->is($employee)) {
            return false;
        }

        if ($user->isHrd()) {
            return true;
        }

        if ($reviewer === null || ! $reviewer->is_active) {
            return false;
        }

        $visited = [$employee->id];

        for ($boss = $employee->activeSupervisor(); $boss !== null && ! in_array($boss->id, $visited, true); $boss = $boss->activeSupervisor()) {
            if ($boss->is($reviewer)) {
                return true;
            }

            $visited[] = $boss->id;
        }

        return false;
    }

    public function create(Employee $employee, KpiTemplate $template, int $year, int $number, User $actor): PerformanceReview
    {
        $this->ensure(self::canReview($actor, $employee), 'Penilaian dibuat oleh atasan karyawan atau HRD, bukan oleh karyawan sendiri.');
        $this->ensure($employee->is_active, 'Karyawan sudah tidak aktif.');
        $this->ensure($template->is_active && ($template->department_id === null || (int) $template->department_id === (int) $employee->department_id), 'Rancangan KPI ini tidak berlaku untuk departemen karyawan.');
        $this->ensure($number >= 1 && $number <= $template->period_type->periodsPerYear() && $year >= 2000 && $year <= 2100, 'Periode tidak valid.');

        $metrics = $template->metrics;
        $this->ensure(self::validateMetrics($metrics->map(fn ($metric): array => $metric->only(['name', 'weight', 'target', 'unit', 'direction', 'evidence_source']))->all()) === null, 'Rancangan KPI belum valid: periksa bobot dan target indikatornya.');

        $exists = PerformanceReview::query()->where(['employee_id' => $employee->id, 'kpi_template_id' => $template->id, 'period_year' => $year, 'period_number' => $number])->exists();
        $this->ensure(! $exists, 'Penilaian karyawan ini untuk periode tersebut sudah ada.');

        return DB::transaction(function () use ($employee, $template, $year, $number, $actor, $metrics): PerformanceReview {
            $review = PerformanceReview::query()->create([
                'employee_id' => $employee->id,
                'kpi_template_id' => $template->id,
                'period_type' => $template->period_type,
                'period_year' => $year,
                'period_number' => $number,
                'reviewer_user_id' => $actor->id,
                'status' => PerformanceReviewStatus::Draft,
            ]);

            foreach ($metrics as $metric) {
                $review->lines()->create($metric->only(['name', 'weight', 'target', 'unit', 'direction', 'evidence_source']));
            }

            return $review;
        });
    }

    public function canEdit(PerformanceReview $review, User $user): bool
    {
        return $review->status === PerformanceReviewStatus::Draft && self::canReview($user, $review->employee);
    }

    /**
     * Menyimpan capaian. Skor total baru dihitung bila semua indikator sudah terisi.
     *
     * @param  array<int, array{actual: float|int|string|null, evidence_note?: string|null}>  $actuals  ID baris => capaian
     */
    public function saveActuals(PerformanceReview $review, User $actor, array $actuals, ?string $strengths, ?string $improvements): void
    {
        $this->ensure($this->canEdit($review, $actor), 'Penilaian yang sudah terbit tidak bisa diubah.');

        DB::transaction(function () use ($review, $actor, $actuals, $strengths, $improvements): void {
            $total = 0.0;
            $complete = true;

            foreach ($review->lines as $line) {
                $value = $actuals[$line->id]['actual'] ?? null;
                $actual = $value === null || $value === '' ? null : (float) $value;
                $score = $line->direction->score($line->target, $actual);
                $this->ensure($actual === null || $score !== null, "Capaian \"{$line->name}\" tidak valid".($line->direction === KpiDirection::Rating ? ' (isi angka bulat 1–5).' : '.'));

                $line->update([
                    'actual' => $actual,
                    'score' => $score === null ? null : round($score, 2),
                    'evidence_note' => trim((string) ($actuals[$line->id]['evidence_note'] ?? '')) ?: null,
                ]);

                $complete = $complete && $score !== null;
                $total += ($score ?? 0) * $line->weight / 100;
            }

            $score = $complete ? round($total, 2) : null;

            $review->update([
                'score' => $score,
                'grade' => $score === null ? null : PerformanceReview::gradeFor($score),
                'strengths' => trim((string) $strengths) ?: null,
                'improvements' => trim((string) $improvements) ?: null,
                'reviewer_user_id' => $actor->id,
            ]);
        });
    }

    public function publish(PerformanceReview $review, User $actor): void
    {
        $this->ensure($this->canEdit($review, $actor), 'Penilaian ini tidak bisa diterbitkan oleh Anda.');
        $this->ensure($review->score !== null, 'Isi capaian semua indikator sebelum menerbitkan.');
        $this->ensure(trim((string) $review->strengths) !== '' && trim((string) $review->improvements) !== '', 'Isi catatan kekuatan dan hal yang perlu ditingkatkan sebelum menerbitkan.');

        $review->update(['status' => PerformanceReviewStatus::Published, 'published_at' => now(), 'reviewer_user_id' => $actor->id]);
        $review->employee->user?->notify(new PerformanceReviewPublished($review));
    }

    /**
     * HRD bisa membuka kembali penilaian yang sudah terbit untuk dikoreksi.
     */
    public function reopen(PerformanceReview $review, User $actor): void
    {
        $this->ensure($actor->isHrd() && $review->status === PerformanceReviewStatus::Published && ! $actor->employee?->is($review->employee), 'Hanya HRD yang bisa membuka kembali penilaian terbit.');

        $review->update(['status' => PerformanceReviewStatus::Draft, 'published_at' => null]);
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new BusinessRuleException($message);
        }
    }
}
