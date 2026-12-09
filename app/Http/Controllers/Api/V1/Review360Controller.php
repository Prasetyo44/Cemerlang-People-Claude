<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Review360Status;
use App\Http\Controllers\Controller;
use App\Models\Review360Participant;
use App\Models\Review360Rater;
use App\Models\User;
use App\Services\Review360Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Penilaian 360 dari HP: rekan kerja yang perlu dinilai, menyimpan penilaian, dan hasil diri sendiri yang sudah terbit.
 * Menjalankan putaran dan memilih penilai tetap di website (HRD).
 */
class Review360Controller extends Controller
{
    public function __construct(private Review360Service $service) {}

    public function tasks(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tasks = $user->employee === null ? collect() : $this->service->openTasksFor($user->employee);

        return response()->json([
            'data' => $tasks->map(fn (Review360Rater $rater): array => $this->task($rater))->values(),
            'scale' => [1 => 'Sangat kurang', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat baik'],
        ]);
    }

    public function submit(Request $request, Review360Rater $rater): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['required', 'integer', 'between:1,5'],
            'strengths' => ['nullable', 'string', 'max:1000'],
            'improvements' => ['nullable', 'string', 'max:1000'],
        ]);

        $rater->load('participant.cycle');
        $this->service->submit($rater, $request->user(), $data['answers'], $data['strengths'] ?? null, $data['improvements'] ?? null);

        return response()->json(['data' => $this->task($rater->refresh()->load(['participant.employee.department', 'participant.employee.position', 'participant.cycle']))]);
    }

    public function results(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $participants = Review360Participant::query()
            ->where('employee_id', $user->employee?->id ?? 0)
            ->whereHas('cycle', fn ($query) => $query->where('status', Review360Status::Published))
            ->with(['cycle', 'raters'])
            ->latest('id')->limit(20)->get();

        return response()->json(['data' => $participants->map(fn (Review360Participant $participant): array => [
            'id' => $participant->id,
            'cycle' => $participant->cycle->name,
            'published_at' => $participant->cycle->published_at?->toIso8601String(),
            ...$this->service->result($participant),
        ])->values()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function task(Review360Rater $rater): array
    {
        $participant = $rater->participant;
        $cycle = $participant->cycle;

        return [
            'id' => $rater->id,
            'employee' => $participant->employee->name,
            'position' => $participant->employee->position?->name,
            'department' => $participant->employee->department?->name,
            'relation' => $rater->relation->value,
            'relation_label' => $rater->relation->getLabel(),
            'cycle' => $cycle->name,
            'deadline' => $cycle->deadline->toDateString(),
            'questions' => array_values($cycle->questions),
            'answers' => array_values(array_map('intval', (array) $rater->answers)),
            'strengths' => $rater->strengths,
            'improvements' => $rater->improvements,
            'submitted_at' => $rater->submitted_at?->toIso8601String(),
            'can_edit' => $cycle->acceptsAnswers(),
        ];
    }
}
