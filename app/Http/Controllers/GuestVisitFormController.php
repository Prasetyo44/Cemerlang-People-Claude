<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Models\Setting;
use App\Services\GuestVisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Form kunjungan customer di website, tanpa login. Data langsung masuk ke menu Customer Visit (HRD dan Tim IT).
 */
class GuestVisitFormController extends Controller
{
    public function show(): View
    {
        return view('guest-visit.form', [
            'settings' => GuestVisitService::formSettings(),
            'company' => (string) Setting::get('company.name'),
            'maxDate' => now()->addDays(GuestVisitService::MAX_DAYS_AHEAD)->toDateString(),
        ]);
    }

    public function store(Request $request, GuestVisitService $service): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->route('guest-visit.form')->with('guest_visit_code', 'TERKIRIM');
        }

        $data = $request->validate(GuestVisitService::rules(), [
            'phone.regex' => 'Nomor HP hanya boleh berisi angka, spasi, +, atau tanda hubung.',
        ], [
            'visitor_name' => 'nama lengkap',
            'company_name' => 'nama perusahaan',
            'phone' => 'nomor HP / WhatsApp',
            'visitor_count' => 'jumlah orang',
            'host_name' => 'ingin bertemu dengan',
            'visit_date' => 'tanggal kunjungan',
            'visit_time' => 'jam kunjungan',
            'purpose' => 'keperluan',
            'vehicle_plate' => 'plat kendaraan',
        ]);

        try {
            $visit = $service->submitFromWeb($data, $request->ip());
        } catch (BusinessRuleException $exception) {
            return back()->withInput()->withErrors(['form' => $exception->getMessage()]);
        }

        return redirect()->route('guest-visit.form')->with('guest_visit_code', $visit->code);
    }
}
