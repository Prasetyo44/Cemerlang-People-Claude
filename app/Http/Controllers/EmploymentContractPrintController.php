<?php

namespace App\Http\Controllers;

use App\Models\EmploymentContract;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmploymentContractService;
use Illuminate\View\View;

class EmploymentContractPrintController extends Controller
{
    /**
     * Kontrak kerja siap cetak atau disimpan PDF dari browser, lengkap dengan tanda tangan elektronik dan jejak penandatanganan.
     * Upah disamarkan untuk HRD dan Tim IT.
     */
    public function __invoke(EmploymentContract $contract, EmploymentContractService $service): View
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->can('view', $contract), 403);
        $contract->load('employee');

        return view('print.employment-contract', [
            'contract' => $contract,
            'body' => $contract->body !== null
                ? $contract->bodyFor($user)
                : str_replace(EmploymentContract::WAGE_PLACEHOLDER, $contract->wageText($user), $service->render($contract)),
            'company' => [
                'name' => (string) Setting::get('company.name'),
                'address' => (string) Setting::get('company.address'),
                'city' => (string) Setting::get('company.city'),
            ],
        ]);
    }
}
