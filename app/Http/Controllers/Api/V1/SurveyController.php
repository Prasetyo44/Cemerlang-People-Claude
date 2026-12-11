<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SurveyStatus;
use App\Http\Controllers\Controller;
use App\Models\Survey;
use App\Models\User;
use App\Services\SurveyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Survei anonim dari HP: daftar survei yang perlu diisi dan kirim jawaban. Rekap hanya di website (HRD/Direksi).
 */
class SurveyController extends Controller
{
    public function __construct(private SurveyService $service) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $surveys = $user->employee === null ? collect() : $this->service->openFor($user->employee);

        return response()->json(['data' => $surveys->map(fn (Survey $survey): array => [
            'id' => $survey->id,
            'title' => $survey->title,
            'description' => $survey->description,
            'closes_on' => $survey->closes_on?->toDateString(),
            'questions' => array_values((array) $survey->questions),
        ])->values()]);
    }

    public function answer(Request $request, Survey $survey): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->employee === null || $survey->status === SurveyStatus::Draft, 404);

        $data = $request->validate(['answers' => ['present', 'array']]);
        $this->service->answer($survey, $user->employee, array_map(fn (int $index): mixed => $data['answers'][$index] ?? null, array_keys((array) $survey->questions)));

        return response()->json(['message' => 'Terima kasih, jawaban Anda tersimpan tanpa nama.']);
    }
}
