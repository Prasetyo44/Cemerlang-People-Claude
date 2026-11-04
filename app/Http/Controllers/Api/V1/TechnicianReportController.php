<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TechnicianReportForm;
use App\Enums\TechnicianVisitPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveTechnicianReportRequest;
use App\Http\Resources\TechnicianReportResource;
use App\Models\TechnicianReport;
use App\Services\TechnicianReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Laporan kunjungan teknisi cat dan tinta dari aplikasi Android. Diisi kapan saja, tanpa GPS.
 */
class TechnicianReportController extends Controller
{
    public function __construct(private TechnicianReportService $service) {}

    /**
     * Isi formulir untuk aplikasi: tujuan kunjungan, kolom ukuran/trial, dan formulir yang disarankan.
     */
    public function options(Request $request): JsonResponse
    {
        $employee = $request->user()->employee->load(['department', 'position']);
        $pairs = fn (array $labels): array => collect($labels)->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all();

        return response()->json([
            'forms' => array_map(fn (TechnicianReportForm $form): array => [
                'value' => $form->value,
                'label' => $form->getLabel(),
                'title' => $form->title(),
                'document_no' => $form->documentInfo()['document_no'],
                'purposes' => array_map(fn (TechnicianVisitPurpose $purpose): array => ['value' => $purpose->value, 'label' => $form->purposeLabel($purpose)], $form->purposes()),
                'has_conclusion' => $form->hasConclusion(),
            ], TechnicianReportForm::cases()),
            'paint_measurements' => $pairs(TechnicianReportForm::PAINT_MEASUREMENTS),
            'ink_trial_fields' => $pairs(TechnicianReportForm::INK_TRIAL_FIELDS),
            'ink_unit_columns' => $pairs(TechnicianReportForm::INK_UNIT_COLUMNS),
            'ink_lot_fields' => $pairs(TechnicianReportForm::INK_LOT_FIELDS),
            'ink_unit_rows' => TechnicianReportForm::INK_UNIT_ROWS,
            'max_photos' => TechnicianReport::MAX_PHOTOS,
            'default_form' => (TechnicianReportForm::guessFor($employee) ?? TechnicianReportForm::Paint)->value,
            'employee_name' => $employee->name,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $reports = TechnicianReport::query()
            ->with('employee')
            ->where('employee_id', $request->user()->employee->id)
            ->latest('visit_date')
            ->latest('id')
            ->paginate(20);

        return TechnicianReportResource::collection($reports);
    }

    public function show(TechnicianReport $technicianReport): TechnicianReportResource
    {
        Gate::authorize('view', $technicianReport);

        return new TechnicianReportResource($technicianReport->load(['employee', 'attachments']));
    }

    public function store(SaveTechnicianReportRequest $request): JsonResponse
    {
        Gate::authorize('create', TechnicianReport::class);

        $report = $this->service->create(
            $request->user()->employee,
            $request->user(),
            $request->validated(),
            $request->file('photos') ?? [],
            $request->file('customer_signature'),
        );

        return (new TechnicianReportResource($report->load(['employee', 'attachments'])))->response()->setStatusCode(201);
    }

    /**
     * Dipanggil dengan POST (multipart) karena aplikasi mengirim foto dan tanda tangan.
     */
    public function update(SaveTechnicianReportRequest $request, TechnicianReport $technicianReport): TechnicianReportResource
    {
        Gate::authorize('update', $technicianReport);

        $report = $this->service->update(
            $technicianReport,
            $request->user(),
            $request->validated(),
            $request->file('photos') ?? [],
            array_map('intval', $request->input('remove_photo_ids', [])),
            $request->file('customer_signature'),
        );

        return new TechnicianReportResource($report->load(['employee', 'attachments']));
    }

    public function destroy(TechnicianReport $technicianReport): Response
    {
        Gate::authorize('delete', $technicianReport);

        $this->service->delete($technicianReport);

        return response()->noContent();
    }
}
