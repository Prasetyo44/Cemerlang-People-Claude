<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\EmployeeRequestPrintController;
use App\Http\Controllers\OvertimePrintController;
use App\Http\Controllers\PayslipPrintController;
use App\Http\Controllers\ReimbursementPrintController;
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

Route::get('lembur/{overtimeRequest}/cetak', OvertimePrintController::class)
    ->middleware('auth')
    ->name('overtime.print');

Route::get('pengajuan/{employeeRequest}/cetak', EmployeeRequestPrintController::class)
    ->middleware('auth')
    ->name('employee-requests.print');
