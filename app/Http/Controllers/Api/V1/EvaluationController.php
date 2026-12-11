<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EvaluationOutcome;
use App\Enums\EvaluationStatus;
use App\Http\Controllers\Controller;
use App\Models\EmployeeEvaluation;
use App\Models\User;
use App\Services\EmployeeEvaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Atasan mengisi evaluasi masa percobaan / akhir kontrak bawahannya dari HP. Keputusan Direksi tetap di website.
 */
class EvaluationController extends Controller
{
    public function __construct(private EmployeeEvaluationService $service) {}

    public function tasks(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $recent = EmployeeEvaluation::query()
            ->where('evaluator_id', $user->employee?->id ?? 0)
            ->whereNot('status', EvaluationStatus::AwaitingSupervisor)
            ->with(['employee.position', 'employee.department'])
            ->latest('submitted_at')->limit(10)->get();

        return response()->json([
            'data' => $this->service->openTasksFor($user)->map(fn (EmployeeEvaluation $evaluation): array => $this->item($evaluation))->values(),
            'done' => $recent->map(fn (EmployeeEvaluation $evaluation): array => $this->item($evaluation))->values(),
            'scale' => [1 => 'Sangat kurang', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat baik'],
        ]);
    }

    public function submit(Request $request, EmployeeEvaluation $evaluation): JsonResponse
    {
        $data = $request->validate([
            'scores' => ['required', 'array'],
            'scores.*' => ['required', 'integer', 'between:1,5'],
            'recommendation' => ['required', Rule::enum(EvaluationOutcome::class)],
            'months' => ['nullable', 'integer', 'between:1,'.EmployeeEvaluationService::MAX_MONTHS],
            'strengths' => ['nullable', 'string', 'max:1000'],
            'improvements' => ['nullable', 'string', 'max:1000'],
        ]);

        $evaluation = $this->service->submit($evaluation, $request->user(), $data['scores'], $data['recommendation'], $data['months'] ?? null, $data['strengths'] ?? null, $data['improvements'] ?? null);

        return response()->json(['data' => $this->item($evaluation->load(['employee.position', 'employee.department']))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(EmployeeEvaluation $evaluation): array
    {
        return [
            'id' => $evaluation->id,
            'employee' => $evaluation->employee->name,
            'position' => $evaluation->employee->position?->name,
            'department' => $evaluation->employee->department?->name,
            'join_date' => $evaluation->employee->join_date?->toDateString(),
            'kind' => $evaluation->kind->value,
            'kind_label' => $evaluation->kind->getLabel(),
            'due_date' => $evaluation->due_date->toDateString(),
            'status' => $evaluation->status->value,
            'status_label' => $evaluation->status->getLabel(),
            'criteria' => array_values((array) $evaluation->criteria),
            'outcomes' => collect($evaluation->kind->outcomes())->map(fn (EvaluationOutcome $outcome): array => ['value' => $outcome->value, 'label' => $outcome->getLabel(), 'needs_months' => $outcome->needsMonths()])->values(),
            'average' => $evaluation->average !== null ? (float) $evaluation->average : null,
            'recommendation_label' => $evaluation->recommendation !== null ? $this->service->outcomeText($evaluation->recommendation, $evaluation->recommended_months) : null,
        ];
    }
}
