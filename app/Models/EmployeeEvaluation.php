<?php

namespace App\Models;

use App\Enums\EvaluationKind;
use App\Enums\EvaluationOutcome;
use App\Enums\EvaluationStatus;
use Database\Factories\EmployeeEvaluationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evaluasi akhir masa percobaan / akhir kontrak satu karyawan. Atasan langsung menilai dan memberi rekomendasi, Direksi memutuskan.
 */
#[Fillable([
    'employee_id', 'kind', 'due_date', 'evaluator_id', 'status', 'criteria', 'scores', 'average', 'strengths', 'improvements',
    'recommendation', 'recommended_months', 'submitted_at', 'decision', 'decision_months', 'decision_note', 'decided_by_user_id', 'decided_at', 'created_by_user_id',
])]
class EmployeeEvaluation extends Model
{
    /** @use HasFactory<EmployeeEvaluationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => EvaluationKind::class,
            'status' => EvaluationStatus::class,
            'recommendation' => EvaluationOutcome::class,
            'decision' => EvaluationOutcome::class,
            'due_date' => 'immutable_date',
            'criteria' => 'array',
            'scores' => 'array',
            'average' => 'decimal:2',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'evaluator_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }

    /**
     * Nilai per kriteria untuk ditampilkan, contoh "Kedisiplinan: 4".
     *
     * @return list<string>
     */
    public function scoreLines(): array
    {
        $scores = (array) $this->scores;

        return array_values(array_map(
            fn (string $criterion, int $index): string => $criterion.': '.($scores[$index] ?? '-'),
            (array) $this->criteria,
            array_keys((array) $this->criteria),
        ));
    }
}
