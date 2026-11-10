<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Models\JobVacancy;
use App\Models\Setting;
use App\Services\RecruitmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Halaman karir untuk umum (tanpa login): daftar lowongan yang dibuka HRD dan form lamaran dengan unggah CV.
 * Lamaran langsung masuk ke menu Rekrutmen.
 */
class CareerController extends Controller
{
    public function index(): View
    {
        $settings = RecruitmentService::careerSettings();

        return view('careers.index', [
            'settings' => $settings,
            'company' => (string) Setting::get('company.name'),
            'vacancies' => $settings['is_open']
                ? JobVacancy::query()->acceptingApplications()->with(['department', 'branch'])->latest()->get()
                : collect(),
        ]);
    }

    public function show(JobVacancy $vacancy): View
    {
        $settings = RecruitmentService::careerSettings();
        abort_unless(session()->has('career_applied') || ($settings['is_open'] && $vacancy->isAcceptingApplications()), 404);

        return view('careers.apply', [
            'settings' => $settings,
            'company' => (string) Setting::get('company.name'),
            'vacancy' => $vacancy,
            'education' => RecruitmentService::EDUCATION,
        ]);
    }

    public function store(Request $request, JobVacancy $vacancy, RecruitmentService $service): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->route('careers.show', $vacancy)->with('career_applied', true);
        }

        $data = $request->validate(RecruitmentService::applicationRules(), [
            'phone.regex' => 'Nomor HP hanya boleh berisi angka, spasi, +, atau tanda hubung.',
            'birth_date.before' => 'Umur pelamar minimal 15 tahun.',
            'birth_date.after' => 'Periksa kembali tanggal lahir.',
            'consent.accepted' => 'Centang persetujuan agar lamaran bisa kami proses.',
            'cv.max' => 'Ukuran CV paling besar 4 MB.',
            'other_file.max' => 'Ukuran berkas paling besar 4 MB.',
            'cv.mimes' => 'CV harus berupa PDF atau foto (JPG/PNG).',
            'other_file.mimes' => 'Berkas harus berupa PDF atau foto (JPG/PNG).',
        ], [
            'name' => 'nama lengkap',
            'email' => 'email',
            'phone' => 'nomor HP / WhatsApp',
            'birth_date' => 'tanggal lahir',
            'last_education' => 'pendidikan terakhir',
            'school_major' => 'jurusan',
            'address' => 'alamat',
            'experience' => 'pengalaman kerja',
            'cv' => 'CV',
            'other_file' => 'berkas lain',
        ]);

        /** @var UploadedFile $cv */
        $cv = $request->file('cv');
        $otherFile = $request->file('other_file');

        try {
            $service->applyFromWeb($vacancy, $data, $cv, $otherFile instanceof UploadedFile ? $otherFile : null, $request->ip());
        } catch (BusinessRuleException $exception) {
            return back()->withInput()->withErrors(['form' => $exception->getMessage()]);
        }

        return redirect()->route('careers.show', $vacancy)->with('career_applied', true);
    }
}
