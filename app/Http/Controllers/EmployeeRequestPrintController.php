<?php

namespace App\Http\Controllers;

use App\Models\EmployeeRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EmployeeRequestPrintController extends Controller
{
    /**
     * Lembar Surat Cuti/Ijin dengan kotak Kode Dok ISO, sama seperti form kertas.
     */
    public function __invoke(EmployeeRequest $employeeRequest): View
    {
        Gate::authorize('view', $employeeRequest);

        return view('print.employee-request', [
            'employeeRequest' => $employeeRequest->load(['employee.department', 'leaveType', 'approvalSteps.actedBy']),
            'printedBy' => auth()->user()->name,
        ]);
    }
}
