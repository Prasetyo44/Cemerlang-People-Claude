<?php

namespace App\Http\Controllers;

use App\Models\Reimbursement;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReimbursementPrintController extends Controller
{
    /**
     * Lembar cetak untuk Finance: pemohon, nota, nominal, penyetuju, dan foto bukti.
     */
    public function __invoke(Reimbursement $reimbursement): View
    {
        Gate::authorize('view', $reimbursement);

        return view('print.reimbursement', [
            'reimbursement' => $reimbursement->load(['employee.department', 'items.attachments', 'approvalSteps.actedBy', 'paidBy']),
            'printedBy' => auth()->user()->name,
        ]);
    }
}
