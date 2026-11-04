<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\TechnicianReport;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class TechnicianReportPrintController extends Controller
{
    /**
     * Laporan teknisi dalam bentuk formulir kertas, siap dicetak atau disimpan sebagai PDF dari browser.
     */
    public function show(TechnicianReport $report): View
    {
        Gate::authorize('view', $report);

        return $this->render($report);
    }

    /**
     * Versi link bertanda tangan digital: dibuka dari HP atau dikirim ke customer tanpa perlu login.
     */
    public function shared(TechnicianReport $report): View
    {
        return $this->render($report);
    }

    private function render(TechnicianReport $report): View
    {
        $report->load(['employee', 'attachments']);

        return view('print.technician-report-'.$report->form->value, [
            'report' => $report,
            'document' => $report->form->documentInfo(),
            'photos' => $report->attachments
                ->filter(fn (Attachment $photo): bool => Storage::disk($photo->disk)->exists($photo->path))
                ->map(fn (Attachment $photo): string => 'data:'.$photo->mime_type.';base64,'.base64_encode((string) Storage::disk($photo->disk)->get($photo->path)))
                ->values(),
        ]);
    }
}
