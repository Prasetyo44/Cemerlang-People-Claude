<?php

namespace App\Http\Controllers;

use App\Models\HrLetter;
use App\Models\Setting;
use App\Models\User;
use Illuminate\View\View;

class HrLetterPrintController extends Controller
{
    /**
     * Surat HR siap cetak atau disimpan sebagai PDF dari browser. Hanya HRD dan karyawan yang bersangkutan.
     */
    public function __invoke(HrLetter $letter): View
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->isHrd() || $user->employee?->is($letter->employee), 403);

        return view('print.hr-letter', [
            'letter' => $letter->load(['employee', 'signer.position']),
            'company' => [
                'name' => (string) Setting::get('company.name'),
                'address' => (string) Setting::get('company.address'),
                'city' => (string) Setting::get('company.city'),
            ],
        ]);
    }
}
