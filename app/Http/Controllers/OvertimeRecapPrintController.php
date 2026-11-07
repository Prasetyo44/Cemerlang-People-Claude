<?php

namespace App\Http\Controllers;

use App\Filament\Pages\OvertimeRecap;
use App\Models\Department;
use App\Models\Setting;
use App\Services\OvertimeCostReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OvertimeRecapPrintController extends Controller
{
    /**
     * Rekap lembur sebulan beserta biayanya, siap dicetak atau disimpan sebagai PDF dari browser.
     */
    public function __invoke(Request $request, OvertimeCostReport $report): View
    {
        abort_unless(OvertimeRecap::canAccess(), 403);

        $validated = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'departemen' => ['nullable', 'integer', 'exists:departments,id'],
        ]);
        $start = CarbonImmutable::createFromFormat('!Y-m', $validated['bulan'] ?? now()->format('Y-m'))->startOfMonth();
        $end = $start->endOfMonth()->startOfDay();
        $departmentId = isset($validated['departemen']) ? (int) $validated['departemen'] : null;
        $participants = $report->participants($start, $end, $departmentId);

        return view('print.overtime-recap', [
            'start' => $start,
            'end' => $end,
            'department' => $departmentId !== null ? Department::query()->find($departmentId)?->name : null,
            'participants' => $participants,
            'report' => $report,
            'perEmployee' => $report->perEmployee($participants),
            'totals' => $report->totals($participants),
            'company' => (string) Setting::get('company.name'),
            'printedBy' => $request->user()->name,
        ]);
    }
}
