<?php

namespace App\Http\Controllers;

use App\Models\PayrollLine;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PayslipPrintController extends Controller
{
    /**
     * Slip gaji untuk dicetak atau disimpan sebagai PDF dari browser.
     */
    public function __invoke(PayrollLine $payrollLine): View
    {
        Gate::authorize('view', $payrollLine);

        return view('print.payslip', [
            'line' => $payrollLine->load('payrollRun'),
            'printedBy' => auth()->user()->name,
        ]);
    }
}
