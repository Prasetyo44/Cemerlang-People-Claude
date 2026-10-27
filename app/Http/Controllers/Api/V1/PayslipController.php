<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PayrollStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PayslipResource;
use App\Models\PayrollLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PayslipController extends Controller
{
    /**
     * Slip gaji milik karyawan, hanya yang sudah dikonfirmasi Direksi.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $lines = PayrollLine::query()
            ->where('employee_id', $request->user()->employee->id)
            ->whereHas('payrollRun', fn ($query) => $query->whereIn('status', [PayrollStatus::Final, PayrollStatus::Paid]))
            ->with('payrollRun')
            ->latest()
            ->paginate(24);

        return PayslipResource::collection($lines);
    }

    public function show(Request $request, PayrollLine $payrollLine): PayslipResource
    {
        abort_unless($payrollLine->employee_id === $request->user()->employee->id, 404);
        Gate::authorize('view', $payrollLine);

        return new PayslipResource($payrollLine->load('payrollRun'));
    }
}
