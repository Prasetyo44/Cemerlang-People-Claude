<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SuggestionCategory;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\SuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Kotak saran dari HP: kirim (boleh anonim), daftar saran atas nama sendiri, dan cek tanggapan dengan kode lacak.
 */
class SuggestionController extends Controller
{
    public function __construct(private SuggestionService $service) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $mine = Suggestion::query()->where('employee_id', $user->employee?->id ?? 0)->latest('id')->limit(50)->get();

        return response()->json([
            'data' => $mine->map(fn (Suggestion $suggestion): array => $this->item($suggestion))->values(),
            'categories' => collect(SuggestionCategory::cases())->map(fn (SuggestionCategory $category): array => ['value' => $category->value, 'label' => $category->getLabel()])->values(),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->employee === null, 403, 'Akun ini belum terhubung ke data karyawan.');

        $data = $request->validate([
            'category' => ['required', Rule::enum(SuggestionCategory::class)],
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
            'anonymous' => ['required', 'boolean'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);

        $suggestion = $this->service->submit($user->employee, $data['category'], $data['title'], $data['body'], (bool) $data['anonymous'], $data['department_id'] ?? null);

        return response()->json(['data' => $this->item($suggestion)], 201);
    }

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $suggestion = $this->service->findByCode($data['code']);

        abort_if($suggestion === null, 404, 'Kode lacak tidak ditemukan.');

        return response()->json(['data' => $this->item($suggestion)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Suggestion $suggestion): array
    {
        return [
            'id' => $suggestion->id,
            'code' => $suggestion->code,
            'title' => $suggestion->title,
            'body' => $suggestion->body,
            'category_label' => $suggestion->category->getLabel(),
            'anonymous' => $suggestion->isAnonymous(),
            'status' => $suggestion->status->value,
            'status_label' => $suggestion->status->getLabel(),
            'response' => $suggestion->response,
            'submitted_on' => $suggestion->submitted_on->toDateString(),
        ];
    }
}
