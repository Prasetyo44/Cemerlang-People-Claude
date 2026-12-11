<?php

namespace App\Http\Controllers;

use App\Models\EmployeeMovement;
use App\Models\Setting;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EmployeeMovementPrintController extends Controller
{
    /**
     * SK mutasi/promosi siap cetak atau disimpan sebagai PDF. HRD, Direksi, dan karyawan yang bersangkutan.
     */
    public function __invoke(EmployeeMovement $movement): View
    {
        Gate::authorize('view', $movement);
        abort_if($movement->number === null, 404);

        return view('print.employee-movement', [
            'movement' => $movement->load(['employee', 'signer.position', 'fromPosition', 'toPosition', 'fromDepartment', 'toDepartment', 'fromBranch', 'toBranch', 'fromSupervisor', 'toSupervisor']),
            'company' => [
                'name' => (string) Setting::get('company.name'),
                'address' => (string) Setting::get('company.address'),
                'city' => (string) Setting::get('company.city'),
            ],
        ]);
    }
}
