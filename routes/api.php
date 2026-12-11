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
use App\Http\Controllers\Api\V1\EvaluationController;
use App\Http\Controllers\Api\V1\GatePassController;
use App\Http\Controllers\Api\V1\InventoryLoanController;
use App\Http\Controllers\Api\V1\LeaveTypeController;
use App\Http\Controllers\Api\V1\MachineLogController;
use App\Http\Controllers\Api\V1\ManagerOverviewController;
use App\Http\Controllers\Api\V1\MyRecordsController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrganizationChartController;
use App\Http\Controllers\Api\V1\OvertimeController;
use App\Http\Controllers\Api\V1\PayslipController;
use App\Http\Controllers\Api\V1\PerformanceReviewController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProfilePhotoController;
use App\Http\Controllers\Api\V1\PurchaseRequestController;
use App\Http\Controllers\Api\V1\ReimbursementController;
use App\Http\Controllers\Api\V1\RepairTicketController;
use App\Http\Controllers\Api\V1\ResignationController;
use App\Http\Controllers\Api\V1\Review360Controller;
use App\Http\Controllers\Api\V1\SafetyController;
use App\Http\Controllers\Api\V1\SecurityHandoverController;
use App\Http\Controllers\Api\V1\SecurityShiftController;
use App\Http\Controllers\Api\V1\ShiftScheduleController;
use App\Http\Controllers\Api\V1\StationeryRequestController;
use App\Http\Controllers\Api\V1\SuggestionController;
use App\Http\Controllers\Api\V1\SupplierVehicleController;
use App\Http\Controllers\Api\V1\SurveyController;
use App\Http\Controllers\Api\V1\TechnicianReportController;
use App\Http\Controllers\Api\V1\TrainingController;
use App\Http\Middleware\AuthenticateMachine;
use App\Http\Middleware\EnsureDeviceIsBound;
use App\Http\Middleware\EnsureEmployeeAccount;
use App\Http\Middleware\EnsureFeatureEnabled;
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

        Route::get('gate/options', [GatePassController::class, 'options'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.options');
        Route::get('gate/permits', [GatePassController::class, 'permits'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.permits');
        Route::get('gate', [GatePassController::class, 'index'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.index');
        Route::post('gate/out', [GatePassController::class, 'checkOut'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.out');
        Route::post('gate/{gatePass}/in', [GatePassController::class, 'checkIn'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.in');
        Route::get('gate/shift', [SecurityShiftController::class, 'show'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.shift');
        Route::post('gate/shift/clock', [SecurityShiftController::class, 'clock'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.shift.clock');
        Route::get('gate/suppliers/options', [SupplierVehicleController::class, 'options'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.suppliers.options');
        Route::get('gate/suppliers', [SupplierVehicleController::class, 'index'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.suppliers.index');
        Route::post('gate/suppliers', [SupplierVehicleController::class, 'store'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.suppliers.store');
        Route::post('gate/suppliers/{check}/out', [SupplierVehicleController::class, 'depart'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.suppliers.out');
        Route::get('gate/schedule', [SecurityHandoverController::class, 'schedule'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.schedule');
        Route::get('gate/handover', [SecurityHandoverController::class, 'current'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover');
        Route::post('gate/handover', [SecurityHandoverController::class, 'start'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.start');
        Route::get('gate/handover/{handover}', [SecurityHandoverController::class, 'show'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.show');
        Route::post('gate/handover/{handover}/entries', [SecurityHandoverController::class, 'addEntry'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.entries');
        Route::delete('gate/handover/{handover}/entries/{entry}', [SecurityHandoverController::class, 'deleteEntry'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.entries.delete');
        Route::post('gate/handover/{handover}/items', [SecurityHandoverController::class, 'updateItems'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.items');
        Route::post('gate/handover/{handover}/hand-over', [SecurityHandoverController::class, 'handOver'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.hand-over');
        Route::post('gate/handover/{handover}/receive', [SecurityHandoverController::class, 'receive'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.receive');
        Route::post('gate/handover/{handover}/acknowledge', [SecurityHandoverController::class, 'acknowledge'])->middleware(EnsureFeatureEnabled::for('security'))->name('gate.handover.acknowledge');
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

        Route::get('announcements', [AnnouncementController::class, 'index'])->middleware(EnsureFeatureEnabled::for('announcements'))->name('announcements.index');

        Route::get('leave-types', [LeaveTypeController::class, 'index'])->middleware(EnsureFeatureEnabled::for('requests'))->name('leave-types.index');

        Route::get('requests', [EmployeeRequestController::class, 'index'])->middleware(EnsureFeatureEnabled::for('requests'))->name('requests.index');
        Route::post('requests/absence', [EmployeeRequestController::class, 'storeAbsence'])->middleware(EnsureFeatureEnabled::for('requests'))->name('requests.absence');
        Route::post('requests/correction', [EmployeeRequestController::class, 'storeCorrection'])->middleware(EnsureFeatureEnabled::for('requests'))->name('requests.correction');
        Route::post('requests/{employeeRequest}/cancel', [EmployeeRequestController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('requests'))->name('requests.cancel');

        Route::get('overtime', [OvertimeController::class, 'index'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.index');
        Route::get('overtime/participants', [OvertimeController::class, 'participants'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.participants');
        Route::post('overtime', [OvertimeController::class, 'store'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.store');
        Route::get('overtime/additions', [OvertimeController::class, 'pendingAdditions'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.additions');
        Route::post('overtime/{overtimeRequest}/participants', [OvertimeController::class, 'addParticipants'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.participants.add');
        Route::post('overtime/{overtimeRequest}/additions/approve', [OvertimeController::class, 'approveAdditions'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.additions.approve');
        Route::post('overtime/{overtimeRequest}/additions/reject', [OvertimeController::class, 'rejectAdditions'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.additions.reject');
        Route::post('overtime/{overtimeRequest}/cancel', [OvertimeController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.cancel');
        Route::post('overtime/participants/{overtimeParticipant}/result', [OvertimeController::class, 'recordResult'])->middleware(EnsureFeatureEnabled::for('overtime'))->name('overtime.result');

        Route::get('reimbursements', [ReimbursementController::class, 'index'])->middleware(EnsureFeatureEnabled::for('reimbursement'))->name('reimbursements.index');
        Route::post('reimbursements', [ReimbursementController::class, 'store'])->middleware(EnsureFeatureEnabled::for('reimbursement'))->name('reimbursements.store');
        Route::post('reimbursements/{reimbursement}/cancel', [ReimbursementController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('reimbursement'))->name('reimbursements.cancel');

        Route::get('visits/options', [CustomerVisitController::class, 'options'])->middleware(EnsureFeatureEnabled::for('visits'))->name('visits.options');
        Route::get('visits', [CustomerVisitController::class, 'index'])->middleware(EnsureFeatureEnabled::for('visits'))->name('visits.index');
        Route::post('visits', [CustomerVisitController::class, 'store'])->middleware(EnsureFeatureEnabled::for('visits'))->middleware('throttle:60,60')->name('visits.store');

        Route::get('technician-reports/options', [TechnicianReportController::class, 'options'])->middleware(EnsureFeatureEnabled::for('technician_reports'))->name('technician-reports.options');
        Route::get('technician-reports', [TechnicianReportController::class, 'index'])->middleware(EnsureFeatureEnabled::for('technician_reports'))->name('technician-reports.index');
        Route::post('technician-reports', [TechnicianReportController::class, 'store'])->middleware(EnsureFeatureEnabled::for('technician_reports'))->middleware('throttle:60,60')->name('technician-reports.store');
        Route::get('technician-reports/{technicianReport}', [TechnicianReportController::class, 'show'])->middleware(EnsureFeatureEnabled::for('technician_reports'))->name('technician-reports.show');
        Route::post('technician-reports/{technicianReport}', [TechnicianReportController::class, 'update'])->middleware(EnsureFeatureEnabled::for('technician_reports'))->name('technician-reports.update');
        Route::delete('technician-reports/{technicianReport}', [TechnicianReportController::class, 'destroy'])->middleware(EnsureFeatureEnabled::for('technician_reports'))->name('technician-reports.destroy');

        Route::get('payslips', [PayslipController::class, 'index'])->middleware(EnsureFeatureEnabled::for('payslips'))->name('payslips.index');
        Route::get('payslips/{payrollLine}', [PayslipController::class, 'show'])->middleware(EnsureFeatureEnabled::for('payslips'))->name('payslips.show');

        Route::get('loans/options', [EmployeeLoanController::class, 'options'])->middleware(EnsureFeatureEnabled::for('loans'))->name('loans.options');
        Route::get('loans', [EmployeeLoanController::class, 'index'])->middleware(EnsureFeatureEnabled::for('loans'))->name('loans.index');
        Route::post('loans', [EmployeeLoanController::class, 'store'])->middleware(EnsureFeatureEnabled::for('loans'))->name('loans.store');
        Route::post('loans/{employeeLoan}/approve', [EmployeeLoanController::class, 'approve'])->middleware(EnsureFeatureEnabled::for('loans'))->name('loans.approve');
        Route::post('loans/{employeeLoan}/reject', [EmployeeLoanController::class, 'reject'])->middleware(EnsureFeatureEnabled::for('loans'))->name('loans.reject');
        Route::post('loans/{employeeLoan}/cancel', [EmployeeLoanController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('loans'))->name('loans.cancel');

        Route::get('stationery/options', [StationeryRequestController::class, 'options'])->middleware(EnsureFeatureEnabled::for('stationery'))->name('stationery.options');
        Route::get('stationery', [StationeryRequestController::class, 'index'])->middleware(EnsureFeatureEnabled::for('stationery'))->name('stationery.index');
        Route::post('stationery', [StationeryRequestController::class, 'store'])->middleware(EnsureFeatureEnabled::for('stationery'))->name('stationery.store');
        Route::post('stationery/{stationeryRequest}/cancel', [StationeryRequestController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('stationery'))->name('stationery.cancel');

        Route::get('inventory-loans/options', [InventoryLoanController::class, 'options'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.options');
        Route::get('inventory-loans', [InventoryLoanController::class, 'index'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.index');
        Route::post('inventory-loans', [InventoryLoanController::class, 'store'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.store');
        Route::get('inventory-loans/{inventoryLoan}', [InventoryLoanController::class, 'show'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.show');
        Route::post('inventory-loans/{inventoryLoan}/approve', [InventoryLoanController::class, 'approve'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.approve');
        Route::post('inventory-loans/{inventoryLoan}/reject', [InventoryLoanController::class, 'reject'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.reject');
        Route::post('inventory-loans/{inventoryLoan}/cancel', [InventoryLoanController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.cancel');
        Route::post('inventory-loans/{inventoryLoan}/hand-over', [InventoryLoanController::class, 'handOver'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.hand-over');
        Route::post('inventory-loans/{inventoryLoan}/confirm-receipt', [InventoryLoanController::class, 'confirmReceipt'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.confirm-receipt');
        Route::post('inventory-loans/{inventoryLoan}/physical-receipt', [InventoryLoanController::class, 'physicalReceipt'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.physical-receipt');
        Route::post('inventory-loans/{inventoryLoan}/return', [InventoryLoanController::class, 'receiveReturn'])->middleware(EnsureFeatureEnabled::for('inventory'))->name('inventory-loans.return');

        Route::get('overview/team', [ManagerOverviewController::class, 'team'])->name('overview.team');
        Route::get('overview/sales', [ManagerOverviewController::class, 'sales'])->middleware(EnsureFeatureEnabled::for('visits'))->name('overview.sales');

        Route::get('my/documents', [MyRecordsController::class, 'documents'])->name('my.documents');
        Route::get('my/schedule', [ShiftScheduleController::class, 'mine'])->middleware(EnsureFeatureEnabled::for('shift_schedules'))->name('my.schedule');
        Route::get('my/trainings', [TrainingController::class, 'mine'])->middleware(EnsureFeatureEnabled::for('training'))->name('my.trainings');
        Route::get('safety/options', [SafetyController::class, 'options'])->middleware(EnsureFeatureEnabled::for('safety'))->name('safety.options');
        Route::get('safety/incidents', [SafetyController::class, 'index'])->middleware(EnsureFeatureEnabled::for('safety'))->name('safety.incidents.index');
        Route::post('safety/incidents', [SafetyController::class, 'store'])->middleware(EnsureFeatureEnabled::for('safety'))->name('safety.incidents.store');
        Route::get('evaluations/tasks', [EvaluationController::class, 'tasks'])->middleware(EnsureFeatureEnabled::for('evaluations'))->name('evaluations.tasks');
        Route::post('evaluations/{evaluation}', [EvaluationController::class, 'submit'])->middleware(EnsureFeatureEnabled::for('evaluations'))->name('evaluations.submit');
        Route::get('suggestions', [SuggestionController::class, 'index'])->middleware(EnsureFeatureEnabled::for('suggestions'))->name('suggestions.index');
        Route::post('suggestions', [SuggestionController::class, 'store'])->middleware(EnsureFeatureEnabled::for('suggestions'))->name('suggestions.store');
        Route::get('suggestions/check', [SuggestionController::class, 'check'])->middleware(EnsureFeatureEnabled::for('suggestions'))->name('suggestions.check');
        Route::get('surveys', [SurveyController::class, 'index'])->middleware(EnsureFeatureEnabled::for('surveys'))->name('surveys.index');
        Route::post('surveys/{survey}/answer', [SurveyController::class, 'answer'])->middleware(EnsureFeatureEnabled::for('surveys'))->name('surveys.answer');
        Route::get('org-chart', OrganizationChartController::class)->middleware(EnsureFeatureEnabled::for('org_chart'))->name('org-chart');
        Route::get('my/ppe', [SafetyController::class, 'myPpe'])->middleware(EnsureFeatureEnabled::for('safety'))->name('my.ppe');
        Route::get('my/documents/{document}/file', [MyRecordsController::class, 'documentFile'])->name('my.documents.file');
        Route::get('my/letters', [MyRecordsController::class, 'letters'])->middleware(EnsureFeatureEnabled::for('hr_letters'))->name('my.letters');
        Route::get('my/contracts', [EmploymentContractController::class, 'index'])->middleware(EnsureFeatureEnabled::for('contracts'))->name('my.contracts');
        Route::post('my/contracts/{contract}/sign', [EmploymentContractController::class, 'sign'])->middleware(EnsureFeatureEnabled::for('contracts'))->name('my.contracts.sign');
        Route::get('my/resignation', [ResignationController::class, 'index'])->middleware(EnsureFeatureEnabled::for('exits'))->name('my.resignation');
        Route::post('my/resignation', [ResignationController::class, 'store'])->middleware(EnsureFeatureEnabled::for('exits'))->name('my.resignation.store');
        Route::post('my/resignation/{exit}/cancel', [ResignationController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('exits'))->name('my.resignation.cancel');

        Route::get('reviews', [PerformanceReviewController::class, 'index'])->middleware(EnsureFeatureEnabled::for('performance'))->name('reviews.index');
        Route::get('reviews/{performanceReview}', [PerformanceReviewController::class, 'show'])->middleware(EnsureFeatureEnabled::for('performance'))->name('reviews.show');
        Route::post('reviews/{performanceReview}', [PerformanceReviewController::class, 'save'])->middleware(EnsureFeatureEnabled::for('performance'))->name('reviews.save');

        Route::get('review360/tasks', [Review360Controller::class, 'tasks'])->middleware(EnsureFeatureEnabled::for('review_360'))->name('review360.tasks');
        Route::post('review360/tasks/{rater}', [Review360Controller::class, 'submit'])->middleware(EnsureFeatureEnabled::for('review_360'))->name('review360.submit');
        Route::get('review360/results', [Review360Controller::class, 'results'])->middleware(EnsureFeatureEnabled::for('review_360'))->name('review360.results');

        Route::get('purchases/options', [PurchaseRequestController::class, 'options'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.options');
        Route::get('purchases', [PurchaseRequestController::class, 'index'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.index');
        Route::post('purchases', [PurchaseRequestController::class, 'store'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.store');
        Route::get('purchases/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.show');
        Route::post('purchases/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.approve');
        Route::post('purchases/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.reject');
        Route::post('purchases/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('purchase'))->name('purchases.cancel');

        Route::get('repairs/options', [RepairTicketController::class, 'options'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.options');
        Route::get('repairs', [RepairTicketController::class, 'index'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.index');
        Route::post('repairs', [RepairTicketController::class, 'store'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.store');
        Route::get('repairs/{repairTicket}', [RepairTicketController::class, 'show'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.show');
        Route::post('repairs/{repairTicket}/update', [RepairTicketController::class, 'update'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.update');
        Route::post('repairs/{repairTicket}/assess', [RepairTicketController::class, 'assess'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.assess');
        Route::post('repairs/{repairTicket}/progress', [RepairTicketController::class, 'progress'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.progress');
        Route::post('repairs/{repairTicket}/complete', [RepairTicketController::class, 'complete'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.complete');
        Route::post('repairs/{repairTicket}/verify', [RepairTicketController::class, 'verify'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.verify');
        Route::post('repairs/{repairTicket}/cancel', [RepairTicketController::class, 'cancel'])->middleware(EnsureFeatureEnabled::for('repairs'))->name('repairs.cancel');

        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('approvals/{approvalStep}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('approvals/{approvalStep}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
    });
});
