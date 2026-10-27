<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\ReimbursementPrintController;
use Illuminate\Support\Facades\Route;

// Halaman web utama dilayani panel Filament di path "/" (lihat AdminPanelProvider).

Route::get('lampiran/{attachment}', [AttachmentController::class, 'show'])
    ->middleware('auth')
    ->name('attachments.show');

Route::get('reimbursement/{reimbursement}/cetak', ReimbursementPrintController::class)
    ->middleware('auth')
    ->name('reimbursements.print');
