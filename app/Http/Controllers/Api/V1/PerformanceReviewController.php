<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PerformanceReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\PerformanceReview;
use App\Models\PerformanceReviewLine;
use App\Models\User;
use App\Services\PerformanceReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Penilaian kinerja dari HP: karyawan melihat hasil yang sudah terbit; atasan/HRD mengisi capaian dan menerbitkan.
 * Membuat penilaian baru (memilih rancangan KPI dan periode) tetap di web.
 */
class PerformanceReviewController extends Controller
{
    public function __construct(private PerformanceReviewService $service) {}

    /**
     * ?filter=menilai: penilaian draft yang bisa diisi pengguna ini. Selain itu: hasil penilaian diri sendiri yang sudah terbit.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reviews = $request->string('filter')->toString() === 'menilai'
            ? PerformanceReview::query()->with(['employee.department', 'lines'])->where('status', PerformanceReviewStatus::Draft)
                ->latest('id')->limit(200)->get()
                ->filter(fn (PerformanceReview $review): bool => $this->service->canEdit($review, $user))
                ->take(50)
            : PerformanceReview::query()->with(['employee.department', 'lines'])
                ->where('employee_id', $user->employee?->id ?? 0)
                ->where('status', PerformanceReviewStatus::Published)
                ->latest('published_at')->limit(50)->get();

        return response()->json(['data' => $reviews->map(fn (PerformanceReview $review): array => $this->row($review, $user))->values()]);
    }

    public function show(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        $this->ensureVisible($request->user(), $performanceReview);

        return response()->json(['data' => $this->row($performanceReview->load(['employee.department', 'lines']), $request->user())]);
    }

    public function save(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        $data = $request->validate([
            'actuals' => ['nullable', 'array'],
            'actuals.*.actual' => ['nullable', 'numeric'],
            'actuals.*.evidence_note' => ['nullable', 'string', 'max:1000'],
            'strengths' => ['nullable', 'string', 'max:2000'],
            'improvements' => ['nullable', 'string', 'max:2000'],
            'publish' => ['nullable', 'boolean'],
        ]);

        $this->service->saveActuals($performanceReview->load('lines'), $request->user(), $data['actuals'] ?? [], $data['strengths'] ?? null, $data['improvements'] ?? null);

        if ($request->boolean('publish')) {
            $this->service->publish($performanceReview->refresh(), $request->user());
        }

        return response()->json(['data' => $this->row($performanceReview->refresh()->load(['employee.department', 'lines']), $request->user())]);
    }

    private function ensureVisible(User $user, PerformanceReview $review): void
    {
        $own = $user->employee?->id === $review->employee_id && $review->status === PerformanceReviewStatus::Published;
        abort_unless($own || PerformanceReviewService::canReview($user, $review->employee), 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PerformanceReview $review, User $user): array
    {
        return [
            'id' => $review->id,
            'employee' => $review->employee?->name,
            'department' => $review->employee?->department?->name,
            'period' => $review->periodLabel(),
            'status' => $review->status->value,
            'score' => $review->score,
            'grade' => $review->grade,
            'grade_label' => $review->gradeLabel(),
            'strengths' => $review->strengths,
            'improvements' => $review->improvements,
            'published_at' => $review->published_at?->toIso8601String(),
            'lines' => $review->lines->map(fn (PerformanceReviewLine $line): array => [
                'id' => $line->id,
                'name' => $line->name,
                'weight' => $line->weight,
                'target' => $line->target,
                'unit' => $line->unit,
                'direction' => $line->direction->value,
                'direction_label' => $line->direction->getLabel(),
                'evidence_source' => $line->evidence_source,
                'actual' => $line->actual,
                'score' => $line->score,
                'evidence_note' => $line->evidence_note,
            ])->values(),
            'can_edit' => $this->service->canEdit($review, $user),
        ];
    }
}
