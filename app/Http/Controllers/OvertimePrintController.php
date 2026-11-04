<?php

namespace App\Http\Controllers;

use App\Models\OvertimeRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OvertimePrintController extends Controller
{
    /**
     * Lembar Surat Perintah Lembur dengan kotak Kode Dok ISO, sama seperti form kertas.
     */
    public function __invoke(OvertimeRequest $overtimeRequest): View
    {
        Gate::authorize('view', $overtimeRequest);

        return view('print.overtime', [
            'overtime' => $overtimeRequest->load(['requester', 'department', 'participants.employee', 'approvalSteps.actedBy']),
            'printedBy' => auth()->user()->name,
        ]);
    }
}
