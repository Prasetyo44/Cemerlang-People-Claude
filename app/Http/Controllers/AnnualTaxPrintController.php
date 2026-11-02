<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Services\AnnualTaxReport;
use Illuminate\View\View;

class AnnualTaxPrintController extends Controller
{
    /**
     * Rincian 1721-A1 satu karyawan, siap cetak. Berisi data gaji, jadi hanya Direksi dan Finance.
     */
    public function __invoke(int $year, Employee $employee, AnnualTaxReport $report): View
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]), 403);

        $row = $report->forYear($year)->firstWhere('employee_id', $employee->id);
        abort_if($row === null, 404);

        return view('print.annual-tax', [
            'year' => $year,
            'row' => $row,
            'note' => $report->note($row),
            'company' => (string) Setting::get('company.name'),
            'printedBy' => $user->name,
        ]);
    }
}
