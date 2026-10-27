<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Enums\VisitOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCustomerVisitRequest;
use App\Http\Resources\CustomerVisitResource;
use App\Models\CustomerVisit;
use App\Services\CustomerVisitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerVisitController extends Controller
{
    public function __construct(private CustomerVisitService $service) {}

    /**
     * Pilihan formulir kunjungan untuk aplikasi, termasuk kelompok yang disarankan untuk karyawan ini.
     */
    public function options(Request $request): JsonResponse
    {
        $options = fn (array $cases): array => array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->getLabel()], $cases);

        return response()->json([
            'categories' => $options(VisitCategory::cases()),
            'activities' => $options(VisitActivity::cases()),
            'outcomes' => $options(VisitOutcome::cases()),
            'default_category' => VisitCategory::guessFor($request->user()->employee->load(['department', 'position']))->value,
            'max_accuracy_m' => CustomerVisitService::MAX_ACCURACY_METERS,
            'max_photo_age_minutes' => CustomerVisitService::MAX_PHOTO_AGE_MINUTES,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $visits = CustomerVisit::query()
            ->where('employee_id', $request->user()->employee->id)
            ->latest()
            ->paginate(20);

        return CustomerVisitResource::collection($visits);
    }

    public function store(StoreCustomerVisitRequest $request): JsonResponse
    {
        $visit = $this->service->record(
            $request->user()->employee,
            $request->user(),
            [...$request->safe()->except('photo'), 'is_mock' => $request->boolean('is_mock')],
            $request->file('photo'),
            $request->header('X-Device-Id'),
        );

        return (new CustomerVisitResource($visit))->response()->setStatusCode(201);
    }
}
