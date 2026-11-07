<?php

use App\Http\Controllers\AnnualTaxPrintController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeeRequestPrintController;
use App\Http\Controllers\GuestVisitFormController;
use App\Http\Controllers\HrLetterPrintController;
use App\Http\Controllers\OvertimePrintController;
use App\Http\Controllers\OvertimeRecapPrintController;
use App\Http\Controllers\PayslipPrintController;
use App\Http\Controllers\ReimbursementPrintController;
use App\Http\Controllers\TechnicianReportPrintController;
use Illuminate\Support\Facades\Route;

// Halaman web utama dilayani panel Filament di path "/" (lihat AdminPanelProvider).

Route::get('lampiran/{attachment}', [AttachmentController::class, 'show'])
    ->middleware('auth')
    ->name('attachments.show');

Route::get('reimbursement/{reimbursement}/cetak', ReimbursementPrintController::class)
    ->middleware('auth')
    ->name('reimbursements.print');

Route::get('slip-gaji/{payrollLine}/cetak', PayslipPrintController::class)
    ->middleware('auth')
    ->name('payslips.print');

Route::get('rekap-lembur/cetak', OvertimeRecapPrintController::class)
    ->middleware('auth')
    ->name('overtime-recap.print');

Route::get('lembur/{overtimeRequest}/cetak', OvertimePrintController::class)
    ->middleware('auth')
    ->name('overtime.print');

Route::get('pengajuan/{employeeRequest}/cetak', EmployeeRequestPrintController::class)
    ->middleware('auth')
    ->name('employee-requests.print');

Route::get('cadangan-data/unduh/{name}', BackupDownloadController::class)
    ->middleware('auth')
    ->where('name', '[A-Za-z0-9.-]+')
    ->name('backups.download');

Route::get('dokumen-karyawan/{document}', [EmployeeDocumentController::class, 'show'])
    ->middleware('auth')
    ->name('employee-documents.show');

Route::get('surat-hr/{letter}/cetak', HrLetterPrintController::class)
    ->middleware('auth')
    ->name('hr-letters.print');

Route::get('pajak-tahunan/{year}/{employee}/cetak', AnnualTaxPrintController::class)
    ->middleware('auth')
    ->whereNumber('year')
    ->name('annual-tax.print');

Route::get('laporan-teknisi/{report}/cetak', [TechnicianReportPrintController::class, 'show'])
    ->middleware('auth')
    ->name('technician-reports.print');

// Link cetak laporan teknisi untuk HP dan customer: tanpa login, berlaku terbatas (lihat TechnicianReport::SHARE_LINK_HOURS).
Route::get('laporan-teknisi/{report}/lihat', [TechnicianReportPrintController::class, 'shared'])
    ->middleware('signed')
    ->name('technician-reports.shared');

// Form kunjungan customer untuk umum (tanpa login). Datanya masuk ke menu Customer Visit.
Route::get('form/kunjungan-customer', [GuestVisitFormController::class, 'show'])->name('guest-visit.form');
Route::post('form/kunjungan-customer', [GuestVisitFormController::class, 'store'])
    ->middleware('throttle:6,1')
    ->name('guest-visit.submit');
