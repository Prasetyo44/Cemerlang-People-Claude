<?php

use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BiodataController;
use App\Http\Controllers\Api\V1\CustomerVisitController;
use App\Http\Controllers\Api\V1\EmployeeLoanController;
use App\Http\Controllers\Api\V1\EmployeeRequestController;
use App\Http\Controllers\Api\V1\EmploymentContractController;
use App\Http\Controllers\Api\V1\GatePassController;
use App\Http\Controllers\Api\V1\InventoryLoanController;
use App\Http\Controllers\Api\V1\LeaveTypeController;
use App\Http\Controllers\Api\V1\MachineLogController;
use App\Http\Controllers\Api\V1\ManagerOverviewController;
use App\Http\Controllers\Api\V1\MyRecordsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OvertimeController;
use App\Http\Controllers\Api\V1\PayslipController;
use App\Http\Controllers\Api\V1\PerformanceReviewController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProfilePhotoController;
use App\Http\Controllers\Api\V1\PurchaseRequestController;
use App\Http\Controllers\Api\V1\ReimbursementController;
use App\Http\Controllers\Api\V1\RepairTicketController;
use App\Http\Controllers\Api\V1\ResignationController;
use App\Http\Controllers\Api\V1\SecurityHandoverController;
use App\Http\Controllers\Api\V1\SecurityShiftController;
use App\Http\Controllers\Api\V1\StationeryRequestController;
use App\Http\Controllers\Api\V1\SupplierVehicleController;
use App\Http\Controllers\Api\V1\TechnicianReportController;
use App\Http\Middleware\AuthenticateMachine;
use App\Http\Middleware\EnsureDeviceIsBound;
use App\Http\Middleware\EnsureEmployeeAccount;
use App\Http\Middleware\RestrictUnapprovedRegistration;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('auth.register');

    Route::post('machine/logs', [MachineLogController::class, 'store'])
        ->middleware([AuthenticateMachine::class, 'throttle:120,1'])
        ->name('machine.logs');

    Route::middleware(['auth:sanctum', EnsureDeviceIsBound::class])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('me', [ProfileController::class, 'show'])->name('me');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
        Route::post('notifications/push-token', [NotificationController::class, 'registerPushToken'])->name('notifications.push-token');

        Route::get('gate/options', [GatePassController::class, 'options'])->name('gate.options');
        Route::get('gate/permits', [GatePassController::class, 'permits'])->name('gate.permits');
        Route::get('gate', [GatePassController::class, 'index'])->name('gate.index');
        Route::post('gate/out', [GatePassController::class, 'checkOut'])->name('gate.out');
        Route::post('gate/{gatePass}/in', [GatePassController::class, 'checkIn'])->name('gate.in');
        Route::get('gate/shift', [SecurityShiftController::class, 'show'])->name('gate.shift');
        Route::post('gate/shift/clock', [SecurityShiftController::class, 'clock'])->name('gate.shift.clock');
        Route::get('gate/suppliers/options', [SupplierVehicleController::class, 'options'])->name('gate.suppliers.options');
        Route::get('gate/suppliers', [SupplierVehicleController::class, 'index'])->name('gate.suppliers.index');
        Route::post('gate/suppliers', [SupplierVehicleController::class, 'store'])->name('gate.suppliers.store');
        Route::post('gate/suppliers/{check}/out', [SupplierVehicleController::class, 'depart'])->name('gate.suppliers.out');
        Route::get('gate/schedule', [SecurityHandoverController::class, 'schedule'])->name('gate.schedule');
        Route::get('gate/handover', [SecurityHandoverController::class, 'current'])->name('gate.handover');
        Route::post('gate/handover', [SecurityHandoverController::class, 'start'])->name('gate.handover.start');
        Route::get('gate/handover/{handover}', [SecurityHandoverController::class, 'show'])->name('gate.handover.show');
        Route::post('gate/handover/{handover}/entries', [SecurityHandoverController::class, 'addEntry'])->name('gate.handover.entries');
        Route::delete('gate/handover/{handover}/entries/{entry}', [SecurityHandoverController::class, 'deleteEntry'])->name('gate.handover.entries.delete');
        Route::post('gate/handover/{handover}/items', [SecurityHandoverController::class, 'updateItems'])->name('gate.handover.items');
        Route::post('gate/handover/{handover}/hand-over', [SecurityHandoverController::class, 'handOver'])->name('gate.handover.hand-over');
        Route::post('gate/handover/{handover}/receive', [SecurityHandoverController::class, 'receive'])->name('gate.handover.receive');
        Route::post('gate/handover/{handover}/acknowledge', [SecurityHandoverController::class, 'acknowledge'])->name('gate.handover.acknowledge');
    });

    Route::middleware(['auth:sanctum', EnsureDeviceIsBound::class, EnsureEmployeeAccount::class])->group(function () {
        Route::get('my/biodata', [BiodataController::class, 'show'])->name('my.biodata');
        Route::post('my/biodata', [BiodataController::class, 'update'])->name('my.biodata.update');
        Route::get('me/photo', [ProfilePhotoController::class, 'show'])->name('me.photo');
        Route::post('me/photo', [ProfilePhotoController::class, 'store'])->name('me.photo.store');
        Route::delete('me/photo', [ProfilePhotoController::class, 'destroy'])->name('me.photo.destroy');
    });

    Route::middleware(['auth:sanctum', EnsureDeviceIsBound::class, EnsureEmployeeAccount::class, RestrictUnapprovedRegistration::class])->group(function () {
        Route::get('attendances', [AttendanceController::class, 'index'])->name('attendances.index');
        Route::post('attendances/clock', [AttendanceController::class, 'clock'])->name('attendances.clock');

        Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');

        Route::get('leave-types', [LeaveTypeController::class, 'index'])->name('leave-types.index');

        Route::get('requests', [EmployeeRequestController::class, 'index'])->name('requests.index');
        Route::post('requests/absence', [EmployeeRequestController::class, 'storeAbsence'])->name('requests.absence');
        Route::post('requests/correction', [EmployeeRequestController::class, 'storeCorrection'])->name('requests.correction');
        Route::post('requests/{employeeRequest}/cancel', [EmployeeRequestController::class, 'cancel'])->name('requests.cancel');

        Route::get('overtime', [OvertimeController::class, 'index'])->name('overtime.index');
        Route::get('overtime/participants', [OvertimeController::class, 'participants'])->name('overtime.participants');
        Route::post('overtime', [OvertimeController::class, 'store'])->name('overtime.store');
        Route::post('overtime/{overtimeRequest}/cancel', [OvertimeController::class, 'cancel'])->name('overtime.cancel');
        Route::post('overtime/participants/{overtimeParticipant}/result', [OvertimeController::class, 'recordResult'])->name('overtime.result');

        Route::get('reimbursements', [ReimbursementController::class, 'index'])->name('reimbursements.index');
        Route::post('reimbursements', [ReimbursementController::class, 'store'])->name('reimbursements.store');
        Route::post('reimbursements/{reimbursement}/cancel', [ReimbursementController::class, 'cancel'])->name('reimbursements.cancel');

        Route::get('visits/options', [CustomerVisitController::class, 'options'])->name('visits.options');
        Route::get('visits', [CustomerVisitController::class, 'index'])->name('visits.index');
        Route::post('visits', [CustomerVisitController::class, 'store'])->middleware('throttle:60,60')->name('visits.store');

        Route::get('technician-reports/options', [TechnicianReportController::class, 'options'])->name('technician-reports.options');
        Route::get('technician-reports', [TechnicianReportController::class, 'index'])->name('technician-reports.index');
        Route::post('technician-reports', [TechnicianReportController::class, 'store'])->middleware('throttle:60,60')->name('technician-reports.store');
        Route::get('technician-reports/{technicianReport}', [TechnicianReportController::class, 'show'])->name('technician-reports.show');
        Route::post('technician-reports/{technicianReport}', [TechnicianReportController::class, 'update'])->name('technician-reports.update');
        Route::delete('technician-reports/{technicianReport}', [TechnicianReportController::class, 'destroy'])->name('technician-reports.destroy');

        Route::get('payslips', [PayslipController::class, 'index'])->name('payslips.index');
        Route::get('payslips/{payrollLine}', [PayslipController::class, 'show'])->name('payslips.show');

        Route::get('loans/options', [EmployeeLoanController::class, 'options'])->name('loans.options');
        Route::get('loans', [EmployeeLoanController::class, 'index'])->name('loans.index');
        Route::post('loans', [EmployeeLoanController::class, 'store'])->name('loans.store');
        Route::post('loans/{employeeLoan}/approve', [EmployeeLoanController::class, 'approve'])->name('loans.approve');
        Route::post('loans/{employeeLoan}/reject', [EmployeeLoanController::class, 'reject'])->name('loans.reject');
        Route::post('loans/{employeeLoan}/cancel', [EmployeeLoanController::class, 'cancel'])->name('loans.cancel');

        Route::get('stationery/options', [StationeryRequestController::class, 'options'])->name('stationery.options');
        Route::get('stationery', [StationeryRequestController::class, 'index'])->name('stationery.index');
        Route::post('stationery', [StationeryRequestController::class, 'store'])->name('stationery.store');
        Route::post('stationery/{stationeryRequest}/cancel', [StationeryRequestController::class, 'cancel'])->name('stationery.cancel');

        Route::get('inventory-loans/options', [InventoryLoanController::class, 'options'])->name('inventory-loans.options');
        Route::get('inventory-loans', [InventoryLoanController::class, 'index'])->name('inventory-loans.index');
        Route::post('inventory-loans', [InventoryLoanController::class, 'store'])->name('inventory-loans.store');
        Route::get('inventory-loans/{inventoryLoan}', [InventoryLoanController::class, 'show'])->name('inventory-loans.show');
        Route::post('inventory-loans/{inventoryLoan}/approve', [InventoryLoanController::class, 'approve'])->name('inventory-loans.approve');
        Route::post('inventory-loans/{inventoryLoan}/reject', [InventoryLoanController::class, 'reject'])->name('inventory-loans.reject');
        Route::post('inventory-loans/{inventoryLoan}/cancel', [InventoryLoanController::class, 'cancel'])->name('inventory-loans.cancel');
        Route::post('inventory-loans/{inventoryLoan}/hand-over', [InventoryLoanController::class, 'handOver'])->name('inventory-loans.hand-over');
        Route::post('inventory-loans/{inventoryLoan}/confirm-receipt', [InventoryLoanController::class, 'confirmReceipt'])->name('inventory-loans.confirm-receipt');
        Route::post('inventory-loans/{inventoryLoan}/physical-receipt', [InventoryLoanController::class, 'physicalReceipt'])->name('inventory-loans.physical-receipt');
        Route::post('inventory-loans/{inventoryLoan}/return', [InventoryLoanController::class, 'receiveReturn'])->name('inventory-loans.return');

        Route::get('overview/team', [ManagerOverviewController::class, 'team'])->name('overview.team');
        Route::get('overview/sales', [ManagerOverviewController::class, 'sales'])->name('overview.sales');

        Route::get('my/documents', [MyRecordsController::class, 'documents'])->name('my.documents');
        Route::get('my/documents/{document}/file', [MyRecordsController::class, 'documentFile'])->name('my.documents.file');
        Route::get('my/letters', [MyRecordsController::class, 'letters'])->name('my.letters');
        Route::get('my/contracts', [EmploymentContractController::class, 'index'])->name('my.contracts');
        Route::post('my/contracts/{contract}/sign', [EmploymentContractController::class, 'sign'])->name('my.contracts.sign');
        Route::get('my/resignation', [ResignationController::class, 'index'])->name('my.resignation');
        Route::post('my/resignation', [ResignationController::class, 'store'])->name('my.resignation.store');
        Route::post('my/resignation/{exit}/cancel', [ResignationController::class, 'cancel'])->name('my.resignation.cancel');

        Route::get('reviews', [PerformanceReviewController::class, 'index'])->name('reviews.index');
        Route::get('reviews/{performanceReview}', [PerformanceReviewController::class, 'show'])->name('reviews.show');
        Route::post('reviews/{performanceReview}', [PerformanceReviewController::class, 'save'])->name('reviews.save');

        Route::get('purchases/options', [PurchaseRequestController::class, 'options'])->name('purchases.options');
        Route::get('purchases', [PurchaseRequestController::class, 'index'])->name('purchases.index');
        Route::post('purchases', [PurchaseRequestController::class, 'store'])->name('purchases.store');
        Route::get('purchases/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->name('purchases.show');
        Route::post('purchases/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])->name('purchases.approve');
        Route::post('purchases/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject'])->name('purchases.reject');
        Route::post('purchases/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->name('purchases.cancel');

        Route::get('repairs/options', [RepairTicketController::class, 'options'])->name('repairs.options');
        Route::get('repairs', [RepairTicketController::class, 'index'])->name('repairs.index');
        Route::post('repairs', [RepairTicketController::class, 'store'])->name('repairs.store');
        Route::get('repairs/{repairTicket}', [RepairTicketController::class, 'show'])->name('repairs.show');
        Route::post('repairs/{repairTicket}/update', [RepairTicketController::class, 'update'])->name('repairs.update');
        Route::post('repairs/{repairTicket}/assess', [RepairTicketController::class, 'assess'])->name('repairs.assess');
        Route::post('repairs/{repairTicket}/progress', [RepairTicketController::class, 'progress'])->name('repairs.progress');
        Route::post('repairs/{repairTicket}/complete', [RepairTicketController::class, 'complete'])->name('repairs.complete');
        Route::post('repairs/{repairTicket}/verify', [RepairTicketController::class, 'verify'])->name('repairs.verify');
        Route::post('repairs/{repairTicket}/cancel', [RepairTicketController::class, 'cancel'])->name('repairs.cancel');

        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('approvals/{approvalStep}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('approvals/{approvalStep}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
    });
});
