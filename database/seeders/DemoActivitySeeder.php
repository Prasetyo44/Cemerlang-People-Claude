<?php

namespace Database\Seeders;

use App\Enums\EvaluationOutcome;
use App\Enums\GatePassKind;
use App\Enums\GateVehicleType;
use App\Enums\GuestVisitStatus;
use App\Enums\IncidentSeverity;
use App\Enums\InventoryCategory;
use App\Enums\InventoryCondition;
use App\Enums\InventoryStatus;
use App\Enums\KpiDirection;
use App\Enums\KpiPeriodType;
use App\Enums\MovementType;
use App\Enums\OvertimeResult;
use App\Enums\OvertimeTiming;
use App\Enums\PayFrequency;
use App\Enums\PayrollAdjustmentKind;
use App\Enums\PurchaseCategory;
use App\Enums\RepairAssetCondition;
use App\Enums\RepairAssetType;
use App\Enums\RepairMethod;
use App\Enums\RepairPriority;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Enums\SuggestionCategory;
use App\Enums\SuggestionStatus;
use App\Enums\TrainingAttendance;
use App\Enums\TrainingType;
use App\Enums\VisitActivity;
use App\Enums\VisitCategory;
use App\Enums\VisitOutcome;
use App\Models\Announcement;
use App\Models\AttendanceMachine;
use App\Models\Branch;
use App\Models\Department;
use App\Models\DepartmentKpi;
use App\Models\DepartmentKpiValue;
use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use App\Models\EmployeeRequest;
use App\Models\GuestVisit;
use App\Models\Holiday;
use App\Models\InventoryItem;
use App\Models\JobVacancy;
use App\Models\KpiTemplate;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\OvertimeType;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\Reimbursement;
use App\Models\RepairTicket;
use App\Models\Review360Participant;
use App\Models\SecurityGuard;
use App\Models\SecurityHandover;
use App\Models\SecurityPostItem;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\SupplierVehicleCheck;
use App\Models\Survey;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Services\ApprovalWorkflow;
use App\Services\CollectiveLeaveService;
use App\Services\CustomerVisitService;
use App\Services\DailyWorkerPay;
use App\Services\DepartmentKpiLibrary;
use App\Services\DocumentNumbering;
use App\Services\EmployeeEvaluationService;
use App\Services\EmployeeExitService;
use App\Services\EmployeeLoanService;
use App\Services\EmployeeMovementService;
use App\Services\EmployeeRequestService;
use App\Services\EmploymentContractService;
use App\Services\GatePassService;
use App\Services\GpsAttendanceService;
use App\Services\GuestVisitService;
use App\Services\HrLetterService;
use App\Services\InventoryLoanService;
use App\Services\KpiPresets;
use App\Services\MachineLogIngestor;
use App\Services\OvertimeService;
use App\Services\PayrollAdjustmentService;
use App\Services\PayrollService;
use App\Services\PerformanceReviewService;
use App\Services\PeriodLockService;
use App\Services\PurchaseService;
use App\Services\RecruitmentService;
use App\Services\ReimbursementService;
use App\Services\RepairTicketService;
use App\Services\Review360Service;
use App\Services\SafetyService;
use App\Services\SecurityAttendanceService;
use App\Services\SecurityHandoverService;
use App\Services\ShiftRoster;
use App\Services\StationeryService;
use App\Services\SuggestionService;
use App\Services\SupplierVehicleService;
use App\Services\SurveyService;
use App\Services\TechnicianReportService;
use App\Services\TrainingService;
use App\Services\WorkCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Isi contoh kegiatan dua minggu terakhir (absensi, cuti, lembur, reimbursement, kunjungan, payroll) supaya
 * semua menu langsung bisa dilihat saat uji coba. Dibuat lewat service yang sama dengan aplikasi, jadi aturan bisnis ikut berlaku.
 * Hanya untuk uji coba, dipanggil dari DemoSeeder. HP contoh dilepas lagi di akhir agar akun bisa login dari HP penguji.
 */
class DemoActivitySeeder extends Seeder
{
    private const DEVICE_ID = 'demo-hp-agus';

    public function run(
        MachineLogIngestor $machineLogs,
        GpsAttendanceService $gps,
        WorkCalendar $calendar,
        EmployeeRequestService $requests,
        OvertimeService $overtime,
        ReimbursementService $reimbursements,
        CustomerVisitService $visits,
        PayrollService $payroll,
        CollectiveLeaveService $collectiveLeaves,
        InventoryLoanService $loans,
        StationeryService $stationery,
        RepairTicketService $repairs,
        PurchaseService $purchases,
        PerformanceReviewService $reviews,
        RecruitmentService $recruitment,
        SecurityAttendanceService $security,
        PeriodLockService $periodLocks,
        PayrollAdjustmentService $adjustments,
    ): void {
        if (EmployeeRequest::query()->exists()) {
            return;
        }

        $now = CarbonImmutable::now();
        $person = fn (string $nik): Employee => Employee::query()->where('nik', $nik)->with('user', 'shift')->sole();
        $sales = $person('DEMO008');
        $sales->user->device()->firstOrCreate([], ['device_id' => self::DEVICE_ID, 'device_name' => 'HP contoh']);

        $machine = AttendanceMachine::query()->firstOrCreate(['serial_number' => 'DEMO0000000001'], [
            'branch_id' => Branch::query()->where('code', 'TGR')->value('id'),
            'name' => 'Magic Fiface Lobby (contoh)',
            'ip_address' => '192.168.2.6',
            'is_active' => true,
        ]);

        $dailyWorkerWeek = app(DailyWorkerPay::class)->lastClosedPeriodStart($now);
        // Hari tidak masuk karyawan Harian Lepas di minggu terakhir yang dilaporkan HRD (lihat dailyWorkers()).
        $dailyWorkerAbsences = [
            'DEMO017' => $dailyWorkerWeek->addDays(4)->toDateString(),
            'DEMO018' => $dailyWorkerWeek->addDays(5)->toDateString(),
            'DEMO019' => $dailyWorkerWeek->addDay()->toDateString(),
        ];

        try {
            foreach (range(14, 1) as $daysAgo) {
                $date = $now->subDays($daysAgo)->startOfDay();
                $events = [];

                foreach (Employee::query()->where('nik', '!=', 'DEMO008')->with('shift')->get() as $index => $employee) {
                    if (! $calendar->isWorkDay($employee, $date) || ($daysAgo + $index) % 11 === 0 || ($dailyWorkerAbsences[$employee->nik] ?? null) === $date->toDateString()) {
                        continue;
                    }

                    $lateMinutes = ($daysAgo + $index) % 7 === 0 ? 20 : 0;
                    $events[] = ['userId' => $employee->machine_pin, 'timestamp' => $date->setTime(7, 45 + ($index % 10))->addMinutes($lateMinutes)->toIso8601String(), 'punch' => 0];
                    $events[] = ['userId' => $employee->machine_pin, 'timestamp' => $date->setTime(17, 5 + $index)->toIso8601String(), 'punch' => 1];
                }

                $machineLogs->ingest($machine, $events);

                if ($calendar->isWorkDay($sales, $date)) {
                    CarbonImmutable::setTestNow($date->setTime(7, 52));
                    $gps->clock($sales, 'in', -6.2001, 106.6402, 12, false, self::DEVICE_ID);
                    CarbonImmutable::setTestNow($date->setTime(17, 10));
                    $gps->clock($sales, 'out', -6.1785, 106.6321, 9, false, self::DEVICE_ID);
                }
            }

            $this->todayCheckIns($machineLogs, $machine, $gps, $calendar, $sales, $now);

            CarbonImmutable::setTestNow($now);
            $this->requestsAndClaims($person, $calendar, $requests, $overtime, $reimbursements, $now);
            $this->visit($sales, $visits, $now);
            $this->salesTeamVisits($person, $visits, $now);
            CarbonImmutable::setTestNow($now);
            $this->announcements($person('DEMO006'), $now);
            $this->shiftRotation($person, $now);
            $this->trainings($person, $now);
            $this->safety($person, $now);
            $this->movements($person, $now);
            $this->evaluations($person, $now);
            $this->suggestionsAndSurvey($person);
            $this->collectiveLeave($collectiveLeaves, $person('DEMO006'), $now);
            $this->inventory($loans, $person, $now);
            $this->stationery($stationery, $person);
            $this->repairs($repairs, $person, $now);
            $this->purchases($purchases, $person, $now);
            $this->performance($reviews, $person, $now);
            $this->review360(app(Review360Service::class), $person, $now);
            $this->recruitment($recruitment, $person('DEMO006')->user, $now);
            $this->contracts(app(EmploymentContractService::class), $person, $now);
            $this->exits(app(EmployeeExitService::class), $person, $now);
            $this->departmentKpis($person('DEMO001')->user, $now);
            $this->security($security, $machineLogs, $machine, $person('DEMO006')->user, $now);
            $this->gatePasses(app(GatePassService::class), $person, $now);
            CarbonImmutable::setTestNow($now);
            $this->securityHandovers(app(SecurityHandoverService::class), $person('DEMO006')->user, $now);
            CarbonImmutable::setTestNow($now);
            $this->supplierVehicles(app(SupplierVehicleService::class), $now);
            CarbonImmutable::setTestNow($now);
            $this->guestVisits(app(GuestVisitService::class), $person('DEMO006')->user, $now);
            $this->technicianReports(app(TechnicianReportService::class), $person, $now);

            $lastMonth = $now->subMonthNoOverflow()->startOfMonth();
            $this->overtimeExamples($person, $calendar, $overtime, $machineLogs, $machine, $lastMonth);
            CarbonImmutable::setTestNow($now);
            $this->dailyWorkers($person, $requests, $dailyWorkerWeek, $dailyWorkerAbsences);
            $this->overtimeExample($person('DEMO003'), $person('DEMO017'), $overtime, $machineLogs, $machine, $dailyWorkerWeek->addDays(6), OvertimeTiming::AfterShift, '17:00', '20:00', 'Bongkar muat bahan baku tinta');
            // Sabtu dihitung lembur, bukan hari masuk HL: contoh jenis lembur dengan hitungan sendiri (menu Jenis Lembur).
            $saturday = $dailyWorkerWeek->addDays(2);
            $this->overtimeExample($person('DEMO003'), $person('DEMO019'), $overtime, $machineLogs, $machine, $saturday, OvertimeTiming::DayOff, '08:00', '15:00', 'Cuci jerigen bekas tinta', OvertimeType::query()->where('name', 'Lembur Cuci Jerigen')->first(), 120);
            $this->overtimeExample($person('DEMO003'), $person('DEMO018'), $overtime, $machineLogs, $machine, $saturday, OvertimeTiming::DayOff, '08:00', '15:00', 'Spray ulang drum pesanan', OvertimeType::query()->where('name', 'Lembur Spray')->first());
            CarbonImmutable::setTestNow($now);

            if (! PayrollRun::query()->exists()) {
                $this->paidPayrolls($payroll, $person, $now, $dailyWorkerWeek);
                $draft = $payroll->create(PayFrequency::Monthly, $lastMonth, $lastMonth->endOfMonth()->startOfDay(), $lastMonth->endOfMonth()->startOfDay(), $person('DEMO002')->user);
                $this->holidayBonusExample($payroll, $draft, $person('DEMO002')->user);
                // Upah HL minggu lalu dibuat HRD (draft): Wawan masih menunggu keputusan HRD, jadi belum bisa dilaporkan ke Finance.
                $hlDays = app(DailyWorkerPay::class);
                $payroll->create(PayFrequency::Weekly, $dailyWorkerWeek, $hlDays->periodEnd($dailyWorkerWeek), $hlDays->payDateFor($hlDays->periodEnd($dailyWorkerWeek)), $person('DEMO006')->user);
            }

            $adjustments->create($person('DEMO005'), null, PayrollAdjustmentKind::Underpaid, 120_000, 'Lembur 2 jam stok opname bulan sebelumnya belum terbayar (BA/HRD/2026/014)', $person('DEMO002')->user);
            $kasbon = app(EmployeeLoanService::class);
            $kasbon->approve($kasbon->submit($person('DEMO005'), 1_500_000, 3, 'Biaya daftar ulang sekolah anak', $person('DEMO005')->user), $person('DEMO002')->user);
            $kasbon->submit($person('DEMO010'), 750_000, 1, 'Servis motor untuk berangkat kerja', $person('DEMO010')->user);
            $letters = app(HrLetterService::class);
            $letters->issue(['type' => 'keterangan_kerja', 'employee_id' => $person('DEMO005')->id, 'issued_on' => $now->toDateString(), 'subject' => 'pengajuan KPR di Bank BCA', 'signer_employee_id' => $person('DEMO006')->id], $person('DEMO006')->user);
            $letters->issue(['type' => 'sp1', 'employee_id' => $person('DEMO010')->id, 'issued_on' => $now->subDays(10)->toDateString(), 'subject' => 'Terlambat masuk kerja 6 kali dalam satu bulan tanpa alasan yang dapat diterima.', 'reference' => 'Peraturan Perusahaan Pasal 12', 'signer_employee_id' => $person('DEMO006')->id], $person('DEMO006')->user);
            $this->paidReimbursement($reimbursements, $person, $now);
            foreach (['2026-12-25' => 'Hari Raya Natal', '2027-01-01' => 'Tahun Baru 2027 Masehi'] as $date => $name) {
                Holiday::query()->firstOrCreate(['date' => $date], ['name' => $name]);
            }
            $periodLocks->close($now->subMonthsNoOverflow(2)->startOfMonth(), 'Rekap absensi sudah dicek dan gaji sudah dibayar.', $person('DEMO006')->user);
        } finally {
            CarbonImmutable::setTestNow();
            $sales->user->device()->delete();
        }
    }

    /**
     * Absen masuk pagi ini (hanya yang jamnya sudah lewat), supaya beranda langsung menampilkan siapa yang sudah hadir.
     */
    private function todayCheckIns(MachineLogIngestor $machineLogs, AttendanceMachine $machine, GpsAttendanceService $gps, WorkCalendar $calendar, Employee $sales, CarbonImmutable $now): void
    {
        $today = $now->startOfDay();
        $events = [];

        foreach (Employee::query()->whereNotIn('nik', ['DEMO007', 'DEMO008'])->with('shift')->get() as $index => $employee) {
            $checkIn = $today->setTime(7, 40 + ($index * 3) % 25)->addMinutes($index % 4 === 3 ? 25 : 0);

            if ($calendar->isWorkDay($employee, $today) && $checkIn->lessThan($now) && $index % 6 !== 5) {
                $events[] = ['userId' => $employee->machine_pin, 'timestamp' => $checkIn->toIso8601String(), 'punch' => 0];
            }
        }

        $machineLogs->ingest($machine, $events);

        if ($calendar->isWorkDay($sales, $today) && $today->setTime(7, 55)->lessThan($now)) {
            CarbonImmutable::setTestNow($today->setTime(7, 55));
            $gps->clock($sales, 'in', -6.2001, 106.6402, 12, false, self::DEVICE_ID);
        }
    }

    /**
     * @param  callable(string): Employee  $person
     */
    private function requestsAndClaims(callable $person, WorkCalendar $calendar, EmployeeRequestService $requests, OvertimeService $overtime, ReimbursementService $reimbursements, CarbonImmutable $now): void
    {
        $staffQc = $person('DEMO005');
        $headQc = $person('DEMO004');
        $sales = $person('DEMO008');
        $nextMonday = $now->next(CarbonImmutable::MONDAY);

        $requests->submitAbsence(
            $staffQc, LeaveType::query()->where('code', 'CT')->sole(), $nextMonday, $nextMonday->addDay(),
            'Acara keluarga di kampung', $staffQc->user,
        );
        $staffHrd = $person('DEMO007');
        $sickDay = $now->startOfDay();
        while (! $calendar->isWorkDay($staffHrd, $sickDay)) {
            $sickDay = $sickDay->subDay();
        }
        $requests->submitAbsence(
            $staffHrd, LeaveType::query()->where('code', 'SK')->sole(), $sickDay, $sickDay,
            'Demam, istirahat sesuai surat dokter', $staffHrd->user, [UploadedFile::fake()->image('surat-dokter.jpg', 600, 800)],
        );
        $requests->submitCorrection(
            $staffQc, $now->subDays(3)->startOfDay(), $now->subDays(3)->setTime(7, 55), $now->subDays(3)->setTime(17, 2),
            'Lupa absen di mesin, ada di gudang sejak pagi', $staffQc->user,
        );

        $overtimeDate = $now->addDay()->startOfDay();
        while (! $calendar->isWorkDay($headQc, $overtimeDate)) {
            $overtimeDate = $overtimeDate->addDay();
        }

        $overtime->submit(
            $headQc, $headQc->user, $overtimeDate, OvertimeTiming::AfterShift, '17:00', '20:00', 0,
            'Cek kualitas batch tinta untuk pengiriman besok', 'Lab QC Tinta', [$staffQc->id],
        );

        // Contoh SPL yang sudah disetujui lalu mendadak butuh tambahan orang (menunggu persetujuan cepat).
        $urgentDate = $overtimeDate->addDay();
        while (! $calendar->isWorkDay($headQc, $urgentDate)) {
            $urgentDate = $urgentDate->addDay();
        }
        $urgent = $overtime->submit(
            $headQc, $headQc->user, $urgentDate, OvertimeTiming::AfterShift, '17:00', '19:00', 0,
            'Sortir ulang kemasan tinta yang tertukar label', 'Gudang barang jadi', [$staffQc->id],
        );
        $this->approveAll($urgent);
        $extra = $overtime->eligibleParticipants($headQc, $headQc->user)
            ->first(fn (Employee $employee): bool => ! in_array($employee->id, [$headQc->id, $staffQc->id], true)
                && $calendar->isWorkDay($employee, $urgentDate));

        if ($extra !== null) {
            $overtime->addParticipants($urgent->refresh(), $headQc->user, [$extra->id], 'Truk ekspor datang lebih awal, butuh 1 orang lagi');
        }

        $reimbursements->submit($sales, $sales->user, 'Bensin dan parkir kunjungan toko minggu ini', [
            ['expense_date' => $now->subDays(2)->toDateString(), 'description' => 'Bensin Pertalite', 'amount' => 150000, 'receipts' => [UploadedFile::fake()->image('nota-bensin.jpg', 600, 800)]],
            ['expense_date' => $now->subDay()->toDateString(), 'description' => 'Parkir Toko Sinar Jaya', 'amount' => 5000, 'receipts' => [UploadedFile::fake()->image('nota-parkir.jpg', 600, 800)]],
        ]);
    }

    /**
     * Contoh lembur dan uang makan di bulan lalu untuk Joko (masuk slip gaji bulanan contoh):
     * lembur hari kerja 17.00–20.00 (3 jam, dapat uang makan karena ≥ 3 jam) dan lembur hari Minggu 08.00–13.00 (dikali 2).
     *
     * @param  callable(string): Employee  $person
     */
    private function overtimeExamples(callable $person, WorkCalendar $calendar, OvertimeService $overtime, MachineLogIngestor $machineLogs, AttendanceMachine $machine, CarbonImmutable $lastMonth): void
    {
        $head = $person('DEMO004');
        $staff = $person('DEMO005');

        $weekday = $lastMonth->endOfMonth()->startOfDay();
        while (! $calendar->isWorkDay($staff, $weekday)) {
            $weekday = $weekday->subDay();
        }

        $sunday = $lastMonth->endOfMonth()->startOfDay();
        while (! $sunday->isSunday() || $calendar->isNationalHoliday($sunday)) {
            $sunday = $sunday->subDay();
        }

        $this->overtimeExample($head, $staff, $overtime, $machineLogs, $machine, $weekday, OvertimeTiming::AfterShift, '17:00', '20:00', 'Stok opname gudang bahan akhir bulan');
        $this->overtimeExample($head, $staff, $overtime, $machineLogs, $machine, $sunday, OvertimeTiming::DayOff, '08:00', '13:00', 'Uji warna batch tinta pesanan ekspor');
    }

    /**
     * SPL diajukan sehari sebelumnya, disetujui berjenjang, lalu absen mesin hari itu dicatat supaya lembur dan uang makan terhitung.
     */
    private function overtimeExample(Employee $requester, Employee $participant, OvertimeService $overtime, MachineLogIngestor $machineLogs, AttendanceMachine $machine, CarbonImmutable $date, OvertimeTiming $timing, string $from, string $until, string $work, ?OvertimeType $type = null, ?float $quantity = null): void
    {
        CarbonImmutable::setTestNow($date->subDay()->setTime(9, 0));
        $request = $overtime->submit($requester, $requester->user, $date, $timing, $from, $until, 0, $work, 'Pabrik Tangerang', [$participant->id], $type);
        $this->approveAll($request);

        CarbonImmutable::setTestNow($date->setTime(22, 0));
        [$fromHour] = explode(':', $from);
        [$untilHour] = explode(':', $until);
        $machineLogs->ingest($machine, [
            ['userId' => $participant->machine_pin, 'timestamp' => $date->setTime($timing === OvertimeTiming::DayOff ? (int) $fromHour - 1 : 7, 55)->toIso8601String(), 'punch' => 0],
            ['userId' => $participant->machine_pin, 'timestamp' => $date->setTime((int) $untilHour, 5)->toIso8601String(), 'punch' => 1],
        ]);

        if ($quantity !== null) {
            $overtime->recordResult($request->participants()->sole(), $requester->user, OvertimeResult::Done, "Selesai {$quantity} {$type?->unit_label}", null, $quantity);
        }
    }

    /**
     * Contoh minggu Harian Lepas: Ujang sakit dengan surat dokter (dibayar), Asep cuti duka (HRD putuskan dibayar),
     * Wawan izin pribadi (menunggu keputusan HRD di menu Rekap Harian Lepas).
     *
     * @param  callable(string): Employee  $person
     * @param  array<string, string>  $absences
     */
    private function dailyWorkers(callable $person, EmployeeRequestService $requests, CarbonImmutable $week, array $absences): void
    {
        $hrd = $person('DEMO006')->user;
        $date = fn (string $nik): CarbonImmutable => CarbonImmutable::parse($absences[$nik]);
        CarbonImmutable::setTestNow($week->addDays(6)->setTime(16, 0));

        $ujang = $person('DEMO017');
        $requests->submitAbsence($ujang, LeaveType::query()->where('code', 'SK')->sole(), $date('DEMO017'), $date('DEMO017'),
            'Demam dan batuk, ada surat dokter klinik', $ujang->user, [UploadedFile::fake()->image('surat-dokter-ujang.jpg', 600, 800)]);

        $asep = $person('DEMO018');
        $mourning = $requests->submitAbsence($asep, LeaveType::query()->where('code', 'CD')->sole(), $date('DEMO018'), $date('DEMO018'),
            'Ayah kandung meninggal dunia di Garut', $asep->user);
        $this->approveAll($mourning);
        app(DailyWorkerPay::class)->decide($mourning->refresh(), true, 'Duka orang tua kandung, dibayar sesuai kebijakan HRD', $hrd);

        $wawan = $person('DEMO019');
        $this->approveAll($requests->submitAbsence($wawan, LeaveType::query()->where('code', 'IZ')->sole(), $date('DEMO019'), $date('DEMO019'),
            'Mengurus KTP dan KK di kelurahan', $wawan->user));
    }

    /**
     * Contoh gaji yang sudah selesai: gaji bulanan dua bulan lalu dan upah HL dua minggu lalu sudah dikonfirmasi lalu ditransfer Finance,
     * supaya menu Slip Gaji Saya, slip di HP, file transfer BCA, dan 1721-A1 langsung berisi.
     *
     * @param  callable(string): Employee  $person
     */
    /**
     * Contoh THR: bila ada hari raya dalam 3 bulan setelah periode draft (dan masih 7 hari setelah tanggal bayar), THR ikut dihitung di slip.
     */
    private function holidayBonusExample(PayrollService $payroll, PayrollRun $run, User $director): void
    {
        $holidays = ['2026-12-25' => 'Natal', '2027-03-10' => 'Idul Fitri', '2027-12-25' => 'Natal', '2028-02-27' => 'Idul Fitri'];

        foreach ($holidays as $date => $name) {
            $holiday = CarbonImmutable::parse($date);

            if ($holiday->greaterThanOrEqualTo($run->pay_date->addDays(7)) && $holiday->lessThanOrEqualTo($run->period_start->addMonths(3))) {
                $payroll->setHoliday($run, $name, $holiday, $director);

                return;
            }
        }
    }

    private function paidPayrolls(PayrollService $payroll, callable $person, CarbonImmutable $now, CarbonImmutable $dailyWorkerWeek): void
    {
        $director = $person('DEMO002')->user;
        $finance = $person('DEMO009')->user;
        $month = $now->subMonthsNoOverflow(2)->startOfMonth();
        $monthly = $payroll->create(PayFrequency::Monthly, $month, $month->endOfMonth()->startOfDay(), $month->endOfMonth()->startOfDay(), $director);
        $payroll->finalize($monthly, $director);
        $payroll->markPaid($monthly, $finance, $month->endOfMonth()->startOfDay(), 'KlikBCA Bisnis '.$month->format('m/Y'));

        $hlDays = app(DailyWorkerPay::class);
        $week = $dailyWorkerWeek->subWeek();
        $weekly = $payroll->create(PayFrequency::Weekly, $week, $hlDays->periodEnd($week), $hlDays->payDateFor($hlDays->periodEnd($week)), $person('DEMO006')->user);
        $payroll->finalize($weekly, $person('DEMO006')->user);
        $payroll->markPaid($weekly, $finance, $hlDays->payDateFor($hlDays->periodEnd($week)), 'Transfer upah HL '.$week->format('d/m'));
    }

    /**
     * Contoh reimbursement yang sudah disetujui lengkap dan sudah dicairkan Finance.
     *
     * @param  callable(string): Employee  $person
     */
    private function paidReimbursement(ReimbursementService $reimbursements, callable $person, CarbonImmutable $now): void
    {
        $technician = $person('DEMO015');
        $claim = $reimbursements->submit($technician, $technician->user, 'Tol dan parkir kunjungan servis mesin di Bekasi', [
            ['expense_date' => $now->subDays(9)->toDateString(), 'description' => 'Tol Tangerang–Bekasi PP', 'amount' => 86_000, 'receipts' => [UploadedFile::fake()->image('struk-tol.jpg', 600, 800)]],
            ['expense_date' => $now->subDays(9)->toDateString(), 'description' => 'Parkir pabrik pelanggan', 'amount' => 10_000, 'receipts' => [UploadedFile::fake()->image('karcis-parkir.jpg', 600, 800)]],
        ]);
        $this->approveAll($claim);

        if ($claim->refresh()->status === RequestStatus::Approved) {
            $reimbursements->markPaid(collect([$claim]), $person('DEMO009')->user, $now->subDays(2)->startOfDay(), 'transfer', 'BCA-REIMB-0007');
        }
    }

    /**
     * Menyetujui semua tahap approval dengan siapa pun yang berhak di tiap tahap.
     */
    private function approveAll(EmployeeRequest|OvertimeRequest|Reimbursement $subject): void
    {
        $workflow = app(ApprovalWorkflow::class);
        $users = User::query()->where('is_active', true)->with('employee')->get();

        while (($step = $subject->refresh()->load('approvalSteps')->currentStep()) !== null) {
            $approver = $users->first(fn (User $user): bool => $workflow->canAct($step, $user));

            if ($approver === null) {
                return;
            }

            $workflow->approve($step, $approver, 'Disetujui (data contoh)');
        }
    }

    /**
     * Contoh jadwal shift bergilir produksi Tinta mulai minggu depan: Pagi → Siang → Malam, dua regu bergantian.
     *
     * @param  callable(string): Employee  $person
     */
    private function shiftRotation(callable $person, CarbonImmutable $now): void
    {
        $order = Shift::query()->whereIn('name', ['Shift Pagi', 'Shift Siang', 'Shift Malam'])->get()
            ->sortBy(fn (Shift $shift): int => array_search($shift->name, ['Shift Pagi', 'Shift Siang', 'Shift Malam'], true))
            ->pluck('id')->all();
        $manager = $person('DEMO003')->user;
        $roster = app(ShiftRoster::class);
        $nextWeek = $now->startOfWeek()->addWeek();

        $roster->rotate([$person('DEMO013')->id, $person('DEMO017')->id], $nextWeek, 4, $order, $manager);
        $roster->rotate([$person('DEMO018')->id, $person('DEMO019')->id], $nextWeek, 4, $order, $manager, 1);
    }

    /**
     * Satu pelatihan K3 yang sudah selesai (dengan sertifikat untuk Joko) dan satu pelatihan forklift minggu depan.
     */
    private function trainings(callable $person, CarbonImmutable $now): void
    {
        $service = app(TrainingService::class);
        $hrd = $person('DEMO006')->user;

        $done = $service->create([
            'title' => 'K3 Dasar & Penggunaan APD',
            'type' => TrainingType::Internal->value,
            'provider' => 'HSE & HRD',
            'location' => 'Ruang meeting lantai 2',
            'starts_on' => $now->subDays(20)->toDateString(),
            'ends_on' => $now->subDays(20)->toDateString(),
            'start_time' => '08:00',
            'hours' => 4,
            'certificate_valid_months' => 24,
            'description' => 'Bahaya di area produksi, cara memakai APD, jalur evakuasi, dan pelaporan kecelakaan kerja.',
        ], $hrd);
        CarbonImmutable::setTestNow($now->subDays(25));
        $service->addParticipants($done, [$person('DEMO005')->id, $person('DEMO004')->id, $person('DEMO013')->id], $hrd);
        CarbonImmutable::setTestNow($now);
        $participants = $done->participants()->with('employee')->get()->keyBy(fn (TrainingParticipant $participant): string => $participant->employee->nik);
        $service->complete($done, [
            $participants['DEMO005']->id => ['attendance' => TrainingAttendance::Attended->value, 'passed' => '1', 'score' => 88],
            $participants['DEMO004']->id => ['attendance' => TrainingAttendance::Attended->value, 'passed' => '1', 'score' => 92],
            $participants['DEMO013']->id => ['attendance' => TrainingAttendance::Absent->value, 'notes' => 'Sakit, ikut gelombang berikutnya'],
        ], $hrd);

        Storage::disk('local')->put('dokumen-karyawan/contoh-sertifikat-k3.pdf', '%PDF-1.4 contoh sertifikat');
        $service->attachCertificate($participants['DEMO005']->fresh(), 'dokumen-karyawan/contoh-sertifikat-k3.pdf', 'Sertifikat K3 Dasar - Joko.pdf', 'K3/2026/017', $done->ends_on, $done->ends_on->addMonths(24), $hrd);

        $next = $service->create([
            'title' => 'Operator Forklift (SIO)',
            'type' => TrainingType::External->value,
            'provider' => 'Lembaga pelatihan K3 (contoh)',
            'location' => 'Gudang Barang Jadi',
            'starts_on' => $now->addDays(6)->toDateString(),
            'ends_on' => $now->addDays(7)->toDateString(),
            'start_time' => '08:30',
            'hours' => 16,
            'certificate_valid_months' => 60,
        ], $hrd);
        $service->addParticipants($next, [$person('DEMO005')->id, $person('DEMO017')->id], $hrd);
    }

    /**
     * Contoh K3: kecelakaan hilang hari kerja 40 hari lalu (selesai), hampir celaka (ditindaklanjuti), luka ringan kemarin (baru), dan APD.
     */
    private function safety(callable $person, CarbonImmutable $now): void
    {
        $service = app(SafetyService::class);
        $hrd = $person('DEMO006')->user;
        $hse = Department::query()->where('code', 'HSE')->value('id');
        Setting::put('safety.officer_department_ids', $hse === null ? [] : [$hse]);

        CarbonImmutable::setTestNow($now->subDays(40)->setTime(10, 15));
        $old = $service->report([
            'occurred_at' => $now->subDays(40)->setTime(9, 40)->toDateTimeString(),
            'location' => 'Gudang bahan baku, rak B',
            'severity' => IncidentSeverity::LostTime->value,
            'employee_id' => $person('DEMO017')->id,
            'description' => 'Kaki tertimpa jerigen 20 liter yang jatuh dari rak saat diturunkan tanpa troli.',
            'immediate_action' => 'P3K lalu dibawa ke klinik, istirahat 2 hari.',
        ], [], $person('DEMO003')->user);
        $service->followUp($old, ['lost_days' => 2, 'root_cause' => 'Jerigen diturunkan manual dari rak atas, tidak memakai sepatu safety.', 'corrective_action' => 'Wajib troli untuk jerigen di rak atas, briefing gudang, pembagian sepatu safety.'], $hrd);
        $service->close($old, $hrd);

        CarbonImmutable::setTestNow($now->subDays(3)->setTime(14, 0));
        $nearMiss = $service->report([
            'occurred_at' => $now->subDays(3)->setTime(13, 20)->toDateTimeString(),
            'location' => 'Lantai produksi tinta, dekat mixer 2',
            'severity' => IncidentSeverity::NearMiss->value,
            'description' => 'Tumpahan solvent di lantai, operator hampir terpeleset. Belum ada rambu lantai licin.',
        ], [], $person('DEMO010')->user);
        $service->followUp($nearMiss, ['root_cause' => 'Tumpahan tidak langsung dibersihkan.', 'corrective_action' => 'Sediakan spill kit di dekat mixer dan rambu lantai licin.'], $hrd);

        CarbonImmutable::setTestNow($now->subDay()->setTime(8, 50));
        $service->report([
            'occurred_at' => $now->subDay()->setTime(8, 30)->toDateTimeString(),
            'location' => 'Lab QC tinta',
            'severity' => IncidentSeverity::FirstAid->value,
            'employee_id' => $person('DEMO005')->id,
            'description' => 'Jari tergores pecahan gelas ukur saat mencuci peralatan lab.',
            'immediate_action' => 'Dibersihkan dan diberi plester dari kotak P3K.',
        ], [], $person('DEMO004')->user);
        CarbonImmutable::setTestNow($now);

        $production = Employee::query()->where('is_active', true)->whereIn('nik', ['DEMO013', 'DEMO017', 'DEMO018', 'DEMO019'])->pluck('id')->all();
        $service->issuePpe($production, 'Sepatu safety', '42', 1, $now->subMonths(11)->subDays(25), 12, null, $hrd);
        $service->issuePpe($production, 'Helm safety', null, 1, $now->subMonths(3), 24, null, $hrd);
        $service->issuePpe([$person('DEMO005')->id, $person('DEMO004')->id], 'Kacamata safety', null, 1, $now->subMonths(2), 12, 'Untuk lab QC', $hrd);
    }

    /**
     * Contoh mutasi/promosi: rotasi Rizky ke QC (disetujui, berlaku minggu depan) dan usulan promosi Joko yang menunggu Direksi.
     */
    private function movements(callable $person, CarbonImmutable $now): void
    {
        $service = app(EmployeeMovementService::class);
        $hrd = $person('DEMO006')->user;
        $qc = $person('DEMO005');

        $rotation = $service->propose([
            'employee_id' => $person('DEMO013')->id,
            'type' => MovementType::Rotation->value,
            'effective_date' => $now->addDays(7)->toDateString(),
            'to_position_id' => $qc->position_id,
            'to_department_id' => $qc->department_id,
            'to_supervisor_id' => $person('DEMO004')->id,
            'reason' => 'Penguatan tim QC tinta menjelang kenaikan produksi akhir tahun.',
        ], $hrd);
        $service->approve($rotation, $person('DEMO001')->user, 'Setuju, dampingi 2 minggu pertama.');

        $service->propose([
            'employee_id' => $qc->id,
            'type' => MovementType::Promotion->value,
            'effective_date' => $now->addMonth()->startOfMonth()->toDateString(),
            'to_position_id' => Position::query()->where('name', 'Kepala QC Tinta')->value('id'),
            'reason' => 'Nilai penilaian kinerja dan 360 tahun 2026 sangat baik, lulus K3 Dasar, dan siap memimpin regu QC shift malam.',
        ], $hrd);
    }

    /**
     * Contoh evaluasi masa percobaan: Bayu menunggu keputusan Direksi (sudah dinilai atasannya), Yusuf belum dinilai.
     */
    private function evaluations(callable $person, CarbonImmutable $now): void
    {
        $service = app(EmployeeEvaluationService::class);
        $person('DEMO015')->update(['probation_end_date' => $now->addDays(9)->toDateString()]);
        $person('DEMO016')->update(['probation_end_date' => $now->addDays(16)->toDateString()]);
        $service->createDue();

        $evaluation = EmployeeEvaluation::query()->where('employee_id', $person('DEMO015')->id)->first();
        $evaluator = $evaluation?->evaluator?->user ?? $person('DEMO006')->user;

        if ($evaluation !== null) {
            $service->submit($evaluation, $evaluator, array_slice([4, 4, 5, 4, 3, 4, 4, 4, 4, 4, 4, 4], 0, count($evaluation->criteria)), EvaluationOutcome::Pass, null,
                'Laporan kunjungan rapi, pelanggan puas.', 'Perlu lebih cepat mengirim laporan di hari yang sama.');
        }
    }

    /**
     * Contoh kotak saran (satu anonim, satu bernama yang sudah ditanggapi) dan survei kepuasan kerja yang sedang dibuka.
     */
    private function suggestionsAndSurvey(callable $person): void
    {
        $suggestions = app(SuggestionService::class);
        $hrd = $person('DEMO006')->user;

        $suggestions->submit($person('DEMO010'), SuggestionCategory::Facility, 'Tambah kipas di area packing', 'Siang hari area packing sangat panas, banyak yang pusing. Mohon ditambah kipas besar atau exhaust.', true);
        $named = $suggestions->submit($person('DEMO005'), SuggestionCategory::Idea, 'Checklist kalibrasi alat QC di HP', 'Supaya kalibrasi alat lab tidak terlewat, buat pengingat bulanan untuk tiap alat.', false);
        $suggestions->respond($named, $hrd, SuggestionStatus::InProgress, 'Ide bagus. Sedang dibahas dengan Kepala QC untuk dimasukkan ke jadwal bulanan.');
        RateLimiter::clear('saran:'.$person('DEMO010')->id);
        RateLimiter::clear('saran:'.$person('DEMO005')->id);

        $surveys = app(SurveyService::class);
        $survey = $surveys->save(null, [
            'title' => 'Survei kepuasan kerja 2026',
            'description' => 'Bantu kami memperbaiki tempat kerja. Jawaban anonim.',
            'closes_on' => today()->addDays(14)->toDateString(),
            'questions' => [
                ['text' => 'Saya puas bekerja di perusahaan ini', 'type' => Survey::TYPE_SCALE],
                ['text' => 'Atasan saya memberi arahan yang jelas', 'type' => Survey::TYPE_SCALE],
                ['text' => 'Fasilitas yang paling perlu diperbaiki', 'type' => Survey::TYPE_CHOICE, 'options' => "Kantin\nToilet\nParkir\nMushola\nRuang ganti"],
                ['text' => 'Saran Anda untuk perusahaan', 'type' => Survey::TYPE_TEXT],
            ],
        ], $hrd);
        $surveys->open($survey, $hrd);

        $answers = [
            'DEMO003' => [4, 4, 'Parkir', 'Tambah atap parkir motor'],
            'DEMO004' => [5, 4, 'Kantin', null],
            'DEMO010' => [3, 3, 'Toilet', 'Toilet produksi sering kotor'],
            'DEMO015' => [4, 5, 'Parkir', null],
            'DEMO016' => [4, 3, 'Kantin', 'Menu kantin lebih bervariasi'],
            'DEMO008' => [3, 4, 'Ruang ganti', null],
        ];

        foreach ($answers as $nik => $answer) {
            $surveys->answer($survey, $person($nik), $answer);
        }
    }

    private function announcements(Employee $hrd, CarbonImmutable $now): void
    {
        Announcement::query()->create([
            'title' => 'Libur dan cuti bersama akhir tahun',
            'body' => "Kantor libur tanggal 25 Desember.\nTanggal 24 Desember cuti bersama dan memotong saldo cuti tahunan.\nMohon serahkan pekerjaan yang mendesak sebelum tanggal 24 Desember.",
            'is_pinned' => true,
            'published_at' => $now->subDays(2)->setTime(9, 0),
            'created_by_user_id' => $hrd->user_id,
        ]);
        Announcement::query()->create([
            'title' => 'Pemeriksaan kesehatan karyawan',
            'body' => "Pemeriksaan kesehatan berkala diadakan Kamis depan pukul 08.00 sampai 12.00 di ruang meeting lantai 2.\nDatang dalam keadaan puasa 8 jam.",
            'published_at' => $now->subDay()->setTime(13, 30),
            'expires_on' => $now->addDays(10),
            'created_by_user_id' => $hrd->user_id,
        ]);
    }

    /**
     * Cuti bersama malam Natal tahun ini, selama tanggalnya masih akan datang dan jatuh di hari kerja.
     */
    private function collectiveLeave(CollectiveLeaveService $collectiveLeaves, Employee $hrd, CarbonImmutable $now): void
    {
        $christmasEve = $now->setDate($now->year, 12, 24)->startOfDay();

        if ($christmasEve->isAfter($now) && $christmasEve->isWeekday()) {
            $collectiveLeaves->create("Natal {$now->year}", [$christmasEve->toDateString()], $hrd->user, announce: false);
        }
    }

    /**
     * Beberapa barang inventaris, satu peminjaman yang sudah disetujui (menunggu diserahkan Joko)
     * dan satu yang menunggu persetujuan Sri.
     */
    private function inventory(InventoryLoanService $loans, callable $person, CarbonImmutable $now): void
    {
        $qc = $person('DEMO004');
        $hrd = $person('DEMO006');
        $item = fn (Employee $owner, string $name, InventoryCategory $category, array $attributes = []): InventoryItem => InventoryItem::query()->create([
            'name' => $name, 'department_id' => $owner->department_id, 'category' => $category, 'location' => 'Kantor Pusat Tangerang',
            'custodian' => $owner->name, 'condition' => InventoryCondition::Good, 'status' => InventoryStatus::Spare, 'unit' => 'unit',
            'quantity' => 1, 'acquired_on' => $now->subYear(), ...$attributes,
        ]);

        $laptop = $item($qc, 'Laptop Lenovo ThinkPad E14', InventoryCategory::ComputerIt, ['brand' => 'Lenovo', 'model' => 'E14 Gen 5', 'serial_number' => 'PF4DEMO01', 'unit_cost' => 11_500_000]);
        $item($qc, 'Spektrofotometer warna', InventoryCategory::LabEquipment, ['brand' => 'X-Rite', 'status' => InventoryStatus::InUse, 'location' => 'Lab QC Tinta']);
        $projector = $item($hrd, 'Proyektor ruang meeting', InventoryCategory::Electronics, ['brand' => 'Epson', 'model' => 'EB-X51']);
        $item($hrd, 'Kursi lipat', InventoryCategory::Furniture, ['quantity' => 20, 'unit' => 'buah', 'location' => 'Gudang lantai 2']);

        $approved = $loans->create([
            'inventory_item_id' => $laptop->id, 'quantity' => 1, 'borrower_employee_id' => $person('DEMO008')->id,
            'handover_employee_id' => $person('DEMO005')->id, 'approver_employee_id' => $person('DEMO002')->id,
            'start_date' => $now->toDateString(), 'due_date' => $now->addDays(5)->toDateString(),
            'purpose' => 'Presentasi warna tinta ke customer', 'location' => 'Toko customer area Bekasi', 'accessories' => 'Charger, tas',
        ], $qc->user);
        $loans->approve($approved, $person('DEMO002')->user, 'Kembalikan tepat waktu.');

        $loans->create([
            'inventory_item_id' => $projector->id, 'quantity' => 1, 'borrower_employee_id' => $person('DEMO003')->id,
            'handover_employee_id' => $person('DEMO007')->id, 'approver_employee_id' => $person('DEMO002')->id,
            'start_date' => $now->addDay()->toDateString(), 'due_date' => $now->addDays(2)->toDateString(),
            'purpose' => 'Training operator mesin', 'location' => 'Ruang produksi Tinta',
        ], $hrd->user);
    }

    /**
     * Katalog ATK kantor pusat, satu bon baru dari Joko dan satu bon Maya yang sudah disiapkan.
     */
    private function stationery(StationeryService $stationery, callable $person): void
    {
        $hrd = $person('DEMO006')->user;
        $branchId = $person('DEMO006')->branch_id;
        $items = [];

        foreach ([
            ['ATK-001', 'Pulpen', 'Standard AE7 hitam', 'Alat tulis', 'pcs', 120, 24],
            ['ATK-002', 'Pensil', '2B', 'Alat tulis', 'pcs', 60, 12],
            ['ATK-003', 'Kertas HVS A4', '70 gsm', 'Kertas', 'rim', 8, 10],
            ['ATK-004', 'Map plastik', 'Folio, bening', 'Map & arsip', 'pcs', 40, 10],
            ['ATK-005', 'Stapler', 'No. 10', 'Alat kantor', 'pcs', 6, 2],
            ['ATK-006', 'Isi staples', 'No. 10', 'Alat kantor', 'kotak', 30, 5],
        ] as [$code, $name, $specification, $category, $unit, $stock, $minimum]) {
            $items[$code] = $stationery->createItem([
                'code' => $code, 'name' => $name, 'specification' => $specification, 'category' => $category, 'unit' => $unit,
                'branch_id' => $branchId, 'minimum_stock' => $minimum,
            ], $stock, $hrd);
        }

        $joko = $person('DEMO005');
        $stationery->submit($joko, 'Catatan hasil uji batch tinta', [
            ['stationery_item_id' => $items['ATK-001']->id, 'quantity' => 5],
            ['stationery_item_id' => $items['ATK-004']->id, 'quantity' => 10],
        ], $joko->user);

        $maya = $person('DEMO009');
        $prepared = $stationery->submit($maya, 'Arsip dokumen pajak', [
            ['stationery_item_id' => $items['ATK-003']->id, 'quantity' => 2],
            ['stationery_item_id' => $items['ATK-006']->id, 'quantity' => 3],
        ], $maya->user);
        $stationery->prepare($prepared, $hrd);
    }

    /**
     * Tiga tiket perbaikan: satu baru, satu sedang dikerjakan Hendra, satu menunggu verifikasi pemohon.
     */
    private function repairs(RepairTicketService $repairs, callable $person, CarbonImmutable $now): void
    {
        $rina = $person('DEMO004')->user;
        $andi = $person('DEMO003')->user;
        $hendra = $person('DEMO010');
        $ticket = fn (User $requester, array $data): RepairTicket => $repairs->submit([
            'incident_date' => $now->toDateString(), 'contact' => 'Ext. 214', 'asset_condition' => RepairAssetCondition::Limited, ...$data,
        ], [], $requester);

        $ticket($rina, [
            'asset_type' => RepairAssetType::Machine, 'asset_name' => 'Mixer tinta 200 L', 'asset_code' => 'MSN-TNT-03', 'location' => 'Lantai produksi Tinta',
            'priority' => RepairPriority::High, 'description' => 'Motor mixer berbunyi keras dan putaran tidak stabil sejak shift pagi.',
            'impact' => 'Produksi batch tinta hitam tertunda, sementara memakai mixer cadangan.',
        ]);

        $working = $ticket($andi, [
            'asset_type' => RepairAssetType::Facility, 'asset_name' => 'AC ruang meeting', 'asset_code' => 'AC-RM-01', 'location' => 'Ruang meeting lantai 2',
            'priority' => RepairPriority::Normal, 'description' => 'AC tidak dingin dan meneteskan air ke lantai.', 'impact' => 'Ruang meeting panas, rapat dipindah.',
        ]);
        $repairs->assess($working, $hendra->user, [
            'method' => RepairMethod::InHouse, 'diagnosis' => 'Freon berkurang dan saluran pembuangan tersumbat.',
            'plan' => 'Bersihkan saluran pembuangan lalu isi ulang freon.', 'pic_employee_id' => $hendra->id,
            'target_date' => $now->addDays(2)->toDateString(), 'estimated_cost' => 350_000,
        ]);
        $repairs->addProgress($working, $hendra->user, 'Saluran pembuangan sudah dibersihkan, menunggu freon datang.');

        $finished = $ticket($andi, [
            'asset_type' => RepairAssetType::Vehicle, 'asset_name' => 'Mobil box Grand Max', 'asset_code' => 'B 9123 TXA', 'location' => 'Parkir gudang',
            'priority' => RepairPriority::Normal, 'description' => 'Lampu rem kiri mati dan klakson tidak berbunyi.', 'impact' => 'Mobil belum aman untuk pengiriman.',
        ]);
        $repairs->assess($finished, $hendra->user, [
            'method' => RepairMethod::InHouse, 'diagnosis' => 'Bohlam lampu rem putus, sekring klakson putus.',
            'plan' => 'Ganti bohlam dan sekring, cek kelistrikan.', 'pic_employee_id' => $hendra->id,
            'target_date' => $now->toDateString(), 'estimated_cost' => 75_000,
        ]);
        $repairs->complete($finished, $hendra->user, [
            'work_done' => 'Mengganti bohlam lampu rem kiri dan sekring klakson 15A.', 'test_result' => 'Lampu rem dan klakson berfungsi normal.', 'actual_cost' => 60_000,
        ], []);
    }

    /**
     * Dua purchase: termometer lab Joko menunggu Rina, laptop admin Andi sudah disetujui Sri dan diproses Dewi.
     */
    private function purchases(PurchaseService $purchases, callable $person, CarbonImmutable $now): void
    {
        $purchases->submit([
            'needed_date' => $now->addWeek()->toDateString(), 'purpose' => 'Termometer cadangan untuk uji viskositas tinta',
            'delivery_location' => 'Lab QC Tinta', 'vendor_suggestion' => 'Toko alat lab langganan',
            'lines' => [['name' => 'Termometer digital', 'specification' => '-50 s.d. 300 °C', 'category' => PurchaseCategory::Operational, 'quantity' => 2, 'unit' => 'unit', 'unit_price' => 185_000]],
        ], [], $person('DEMO005')->user);

        $laptop = $purchases->submit([
            'needed_date' => $now->addWeeks(2)->toDateString(), 'purpose' => 'Laptop admin produksi pengganti yang rusak', 'is_urgent' => true,
            'delivery_location' => 'Kantor produksi Tinta', 'extra_cost' => 50_000,
            'lines' => [
                ['name' => 'Laptop 14 inci', 'specification' => 'Core i5, RAM 16 GB, SSD 512 GB', 'category' => PurchaseCategory::It, 'quantity' => 1, 'unit' => 'unit', 'unit_price' => 9_800_000],
                ['name' => 'Mouse nirkabel', 'category' => PurchaseCategory::It, 'quantity' => 1, 'unit' => 'unit', 'unit_price' => 150_000],
            ],
        ], [], $person('DEMO003')->user);
        $purchases->approve($laptop, $person('DEMO002')->user, 'Silakan, pilih garansi resmi.');
        $purchases->startProcessing($laptop, $person('DEMO006')->user, 'Minta penawaran ke 3 toko.');
    }

    /**
     * Rancangan KPI QC (triwulanan) dan umum. Rina sudah menerbitkan penilaian Joko triwulan lalu,
     * Andi masih menyusun draf penilaian Rina.
     */
    private function performance(PerformanceReviewService $reviews, callable $person, CarbonImmutable $now): void
    {
        $joko = $person('DEMO005');
        $template = function (string $name, ?int $departmentId, string $preset): KpiTemplate {
            $template = KpiTemplate::query()->create(['name' => $name, 'department_id' => $departmentId, 'period_type' => KpiPeriodType::Quarterly]);
            $template->metrics()->createMany(collect(KpiPresets::forDepartment($preset))->map(fn (array $metric, int $sort): array => [...$metric, 'sort' => $sort])->all());

            return $template;
        };

        $qc = $template('KPI QC Tinta', $joko->department_id, 'qc');
        $template('KPI umum karyawan', null, 'umum');

        $last = $now->subQuarterNoOverflow();
        $review = $reviews->create($joko, $qc, $last->year, $last->quarter, $person('DEMO004')->user);
        $lines = $review->lines->values();
        $reviews->saveActuals($review, $person('DEMO004')->user, [
            $lines[0]->id => ['actual' => 99, 'evidence_note' => 'Log sampel Juli–September'],
            $lines[1]->id => ['actual' => 99.5, 'evidence_note' => 'Audit ulang 20 sampel'],
            $lines[2]->id => ['actual' => 90],
            $lines[3]->id => ['actual' => 4],
            $lines[4]->id => ['actual' => 5, 'evidence_note' => 'Melatih 2 staf baru'],
        ], 'Teliti dan cepat, aktif membantu rekan baru.', 'Tindakan koreksi perlu ditutup lebih cepat.');
        $reviews->publish($review->refresh(), $person('DEMO004')->user);

        $reviews->create($person('DEMO004'), $qc, $last->year, $last->quarter, $person('DEMO003')->user);
    }

    /**
     * Penilaian 360: semester lalu sudah terbit untuk Rina (bawahan baru 1 orang, jadi kelompok bawahan tidak ditampilkan),
     * semester ini sedang diisi untuk Rina dan Joko. Joko dan Rina masih punya tugas menilai.
     */
    private function review360(Review360Service $reviews, callable $person, CarbonImmutable $now): void
    {
        $hrd = $person('DEMO006')->user;
        $rina = $person('DEMO004');
        $ids = fn (array $niks): array => array_map(fn (string $nik): int => $person($nik)->id, $niks);
        $rate = function (Review360Participant $participant, string $nik, array $answers, ?string $strengths = null, ?string $improvements = null) use ($reviews, $person): void {
            $rater = $participant->raters()->where('rater_employee_id', $person($nik)->id)->sole();
            $reviews->submit($rater, $person($nik)->user, $answers, $strengths, $improvements);
        };

        $last = $reviews->createCycle('Penilaian 360 Semester 1 '.$now->year, $now->subMonths(4)->toDateString(), $hrd);
        $participant = $last->participants()->create(['employee_id' => $rina->id]);
        $reviews->setRaters($participant, [
            'atasan' => $ids(['DEMO003']),
            'rekan' => $ids(['DEMO008', 'DEMO015', 'DEMO016']),
            'bawahan' => $ids(['DEMO005']),
            'terkait' => $ids(['DEMO006', 'DEMO010', 'DEMO011']),
        ], $hrd);
        $reviews->open($last, $hrd);
        $rate($participant, 'DEMO003', [4, 5, 4, 3, 5, 4], 'Hasil uji selalu tepat waktu.', 'Laporan mingguan perlu lebih ringkas.');
        $rate($participant, 'DEMO008', [4, 4, 5, 4, 4, 3], 'Cepat membantu bila ada keluhan customer.');
        $rate($participant, 'DEMO015', [5, 4, 4, 4, 5, 4], 'Teliti dan sabar menjelaskan.', 'Lebih sering berbagi jadwal uji ke tim teknisi.');
        $rate($participant, 'DEMO016', [4, 4, 4, 3, 4, 4], null, 'Komunikasi lewat grup kadang terlambat.');
        $rate($participant, 'DEMO005', [5, 5, 5, 4, 5, 5], 'Mau mengajari staf baru.');
        $rate($participant, 'DEMO006', [4, 4, 4, 4, 5, 3]);
        $rate($participant, 'DEMO010', [3, 4, 4, 3, 4, 3], null, 'Permintaan perbaikan alat lab sebaiknya lewat e-Tiket.');
        $rate($participant, 'DEMO011', [4, 4, 3, 4, 4, 4], 'Data kualitas untuk customer industri lengkap.');
        $reviews->close($last->refresh(), $hrd);
        $reviews->publish($last->refresh(), $hrd);
        $last->update(['opened_at' => $now->subMonths(5), 'closed_at' => $now->subMonths(4), 'published_at' => $now->subMonths(4)->addDays(3)]);

        $current = $reviews->createCycle('Penilaian 360 Semester 2 '.$now->year, $now->addDays(10)->toDateString(), $hrd);
        $reviews->addParticipants($current, [$rina, $person('DEMO005')], $hrd);
        $joko = $current->participants()->where('employee_id', $person('DEMO005')->id)->sole();
        $reviews->setRaters($joko, [
            ...collect($reviews->suggestRaters($person('DEMO005')))->all(),
            'terkait' => $ids(['DEMO006', 'DEMO009', 'DEMO016']),
        ], $hrd);
        $reviews->open($current, $hrd);
        $rate($current->participants()->where('employee_id', $rina->id)->sole(), 'DEMO003', [4, 5, 4, 4, 5, 4], 'Target uji semester ini tercapai.');
        $rate($joko, 'DEMO006', [4, 4, 5, 4, 5, 3], 'Selalu tertib administrasi.');
    }

    /**
     * Karyawan keluar: kontrak Agus habis bulan ini (sedang diproses HRD), dan Maya (Finance) mengajukan resign dari HP.
     */
    private function exits(EmployeeExitService $exits, callable $person, CarbonImmutable $now): void
    {
        $hrd = $person('DEMO006')->user;
        $agus = $person('DEMO008');
        $ended = $exits->record([
            'employee_id' => $agus->id, 'type' => 'kontrak_habis', 'last_working_day' => $agus->contract_end_date->toDateString(),
            'reason' => 'Kontrak tidak diperpanjang sesuai keputusan atasan.',
        ], $hrd);
        $exits->saveChecklist($ended, $hrd, [true, true], 'ID card dan seragam sudah diterima.');

        $exits->submitResignation($person('DEMO009')->user, $now->addDays(35)->toDateString(), 'Melanjutkan kuliah di luar kota.');
    }

    /**
     * Kontrak kerja digital: Rina sudah lengkap ditandatangani, Joko tinggal tanda tangan dari HP,
     * dan perpanjangan kontrak Hendra menunggu tanda tangan Direksi.
     */
    private function contracts(EmploymentContractService $contracts, callable $person, CarbonImmutable $now): void
    {
        $hrd = $person('DEMO006')->user;
        $director = $person('DEMO001')->user;
        $signature = function (int $seed): string {
            $image = imagecreatetruecolor(360, 120);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
            $ink = imagecolorallocate($image, 17, 24, 39);
            imagesetthickness($image, 3);
            $previous = [20, 70];

            for ($x = 30; $x <= 340; $x += 10) {
                $point = [$x, (int) (60 + 35 * sin(($x + $seed * 17) / (18 + $seed)) * cos($x / 53))];
                imageline($image, $previous[0], $previous[1], $point[0], $point[1], $ink);
                $previous = $point;
            }

            ob_start();
            imagepng($image);

            return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        };

        $signed = $contracts->create(['employee_id' => $person('DEMO004')->id, 'type' => 'pkwtt', 'start_date' => '2020-01-06', 'work_location' => 'Pabrik Tangerang'], $hrd);
        $contracts->submit($signed, $hrd);
        $contracts->signAsCompany($signed, $director, 9_500_000, 'bulan', $signature(1), '127.0.0.1', 'President Director');
        $contracts->signAsEmployee($signed->refresh(), $person('DEMO004')->user, true, $signature(2), '127.0.0.1', 'Aplikasi HP · Demo');

        $waiting = $contracts->create([
            'employee_id' => $person('DEMO005')->id, 'type' => 'pkwtt', 'start_date' => $now->startOfMonth()->toDateString(),
            'work_location' => 'Pabrik Tangerang', 'extra_terms' => 'Pengangkatan sebagai karyawan tetap setelah masa kontrak berakhir dengan penilaian baik.',
        ], $hrd);
        $contracts->submit($waiting, $hrd);
        $contracts->signAsCompany($waiting, $director, 8_500_000, 'bulan', $signature(3), '127.0.0.1', 'President Director');

        $renewalStart = $person('DEMO010')->contract_end_date->addDay();
        $renewal = $contracts->create([
            'employee_id' => $person('DEMO010')->id, 'type' => 'pkwt', 'start_date' => $renewalStart->toDateString(),
            'end_date' => $renewalStart->addYear()->subDay()->toDateString(),
        ], $hrd);
        $contracts->submit($renewal, $hrd);
    }

    /**
     * Dua lowongan di halaman karir dan pelamar di tiap tahap: lamaran online baru, tes (psikotes sudah dinilai),
     * wawancara terjadwal, diterima (siap dibuatkan data karyawan), dan ditolak.
     */
    private function recruitment(RecruitmentService $recruitment, User $hrd, CarbonImmutable $now): void
    {
        $qcEmployee = Employee::query()->where('nik', 'DEMO005')->sole();
        $qcVacancy = JobVacancy::query()->create([
            'title' => 'Staf QC Tinta', 'department_id' => $qcEmployee->department_id, 'position_id' => $qcEmployee->position_id,
            'branch_id' => $qcEmployee->branch_id, 'employment_type' => 'kontrak', 'location' => 'Pabrik Tangerang', 'quota' => 2,
            'description' => "Memeriksa warna dan kekentalan tinta hasil produksi.\nMencatat hasil uji di form QC.",
            'requirements' => "Pendidikan minimal SMK/D3 Kimia\nTeliti dan tidak buta warna\nBersedia kerja shift",
            'closes_on' => $now->addWeeks(3)->toDateString(), 'created_by_user_id' => $hrd->id,
        ]);
        $warehouseVacancy = JobVacancy::query()->create([
            'title' => 'Operator Gudang', 'department_id' => $qcEmployee->department_id, 'employment_type' => 'harian_lepas',
            'location' => 'Gudang Tangerang', 'quota' => 3, 'description' => 'Bongkar muat dan menyusun barang di gudang.',
            'requirements' => "Pendidikan minimal SMA/SMK\nSehat jasmani", 'created_by_user_id' => $hrd->id,
        ]);
        $candidate = fn (string $name, JobVacancy $vacancy, string $source, int $daysAgo): array => [
            'name' => $name, 'email' => str($name)->before(' ')->lower().'@contoh.test', 'phone' => sprintf('0812%08d', crc32($name) % 100_000_000),
            'job_vacancy_id' => $vacancy->id, 'source' => $source, 'applied_on' => $now->subDays($daysAgo)->toDateString(),
            'birth_date' => $now->subYears(22 + $daysAgo % 7)->toDateString(), 'last_education' => 'smk', 'school_major' => 'Kimia Analis',
            'address' => 'Jl. Raya Serang KM 12, Tangerang',
        ];

        $new = $recruitment->register([...$candidate('Lestari Putri', $qcVacancy, RecruitmentService::WEB_SOURCE, 2), 'experience' => 'Analis lab 1 tahun di pabrik cat'], [], $hrd);
        $new->events()->update(['action' => 'Melamar lewat website', 'actor_name' => 'Pelamar (website)', 'user_id' => null]);

        $interview = $recruitment->register($candidate('Rizky Pratama', $qcVacancy, 'Referensi karyawan', 9), [], $hrd);
        $recruitment->move($interview, $hrd, ['stage' => 'screening', 'note' => 'CV sesuai, pengalaman lab 2 tahun.']);
        $recruitment->move($interview, $hrd, ['stage' => 'tes', 'title' => 'Psikotes', 'scheduled_at' => $now->subDays(3)->setTime(9, 0)->toDateTimeString(), 'assessor' => 'Dewi (HRD)']);
        $recruitment->recordResult($interview->assessments()->sole(), $hrd, ['score' => 82, 'notes' => 'Logika dan ketelitian baik.']);
        $recruitment->move($interview->refresh(), $hrd, ['stage' => 'interview', 'title' => 'Wawancara user', 'scheduled_at' => $now->addDays(2)->setTime(10, 0)->toDateTimeString(), 'assessor' => 'Rina (Kepala QC)']);

        $testing = $recruitment->register($candidate('Nanda Saputri', $qcVacancy, 'JobStreet', 6), [], $hrd);
        $recruitment->move($testing, $hrd, ['stage' => 'tes', 'title' => 'Tes praktik warna', 'scheduled_at' => $now->addDay()->setTime(13, 0)->toDateTimeString(), 'assessor' => 'Rina (Kepala QC)']);

        $hired = $recruitment->register($candidate('Bayu Saputra', $warehouseVacancy, 'Walk-in', 21), [], $hrd);
        $recruitment->move($hired, $hrd, ['stage' => 'interview', 'title' => 'Wawancara HRD', 'scheduled_at' => $now->subDays(10)->setTime(9, 0)->toDateTimeString(), 'assessor' => 'Dewi (HRD)']);
        $recruitment->recordResult($hired->assessments()->sole(), $hrd, ['result' => 'lulus', 'notes' => 'Siap kerja shift.']);
        $recruitment->move($hired->refresh(), $hrd, ['stage' => 'offering', 'note' => 'Upah harian sesuai ketentuan HL.']);
        $recruitment->move($hired, $hrd, ['stage' => 'diterima', 'planned_join_date' => $now->addWeek()->toDateString()]);

        $rejected = $recruitment->register($candidate('Doni Kurniawan', $qcVacancy, 'JobStreet', 15), [], $hrd);
        $recruitment->move($rejected, $hrd, ['stage' => 'ditolak', 'rejection_reason' => 'Belum memenuhi syarat pendidikan']);
    }

    /**
     * Tiga petugas dari vendor: Slamet absen GPS lewat HP (punya akun), Bambang jaga malam dan scan di mesin,
     * Yusuf pernah dicatat manual oleh HRD karena HP-nya mati.
     */
    private function security(SecurityAttendanceService $security, MachineLogIngestor $machineLogs, AttendanceMachine $machine, User $hrd, CarbonImmutable $now): void
    {
        $branch = Branch::query()->where('code', 'TGR')->sole();
        $dayShift = Shift::query()->where('name', 'Shift Pagi')->sole();
        $nightShift = Shift::query()->where('name', 'Shift Malam')->sole();
        $guard = fn (string $code, string $name, Shift $shift, ?string $pin = null): SecurityGuard => SecurityGuard::query()->create([
            'guard_code' => $code, 'name' => $name, 'vendor_name' => 'PT Garda Aman Sentosa', 'phone' => sprintf('0813%08d', crc32($name) % 100_000_000),
            'branch_id' => $branch->id, 'shift_id' => $shift->id, 'machine_pin' => $pin,
        ]);

        $slamet = $guard('GAS-0112', 'Slamet Riyadi', $dayShift);
        $security->createLogin($slamet, 'slamet@demo.cemerlang.test', 'password', $hrd);
        $bambang = $guard('GAS-0145', 'Bambang Hartono', $nightShift, '9001');
        $yusuf = $guard('GAS-0150', 'Yusuf Maulana', $dayShift);

        $scans = [];

        foreach (range(6, 1) as $daysAgo) {
            $date = $now->subDays($daysAgo)->startOfDay();

            foreach ([['in', $daysAgo === 3 ? '08:22' : '07:5'.($daysAgo % 10)], ['out', '17:0'.($daysAgo % 10)]] as [$direction, $time]) {
                CarbonImmutable::setTestNow($date->setTimeFromTimeString($time));
                $security->clockByGps($slamet, $direction, (float) $branch->latitude + 0.0002, (float) $branch->longitude, 15);
            }

            $scans[] = ['userId' => '9001', 'timestamp' => $date->setTime(19, 48 + $daysAgo)->toIso8601String(), 'punch' => 0];
            $scans[] = ['userId' => '9001', 'timestamp' => $date->addDay()->setTime(5, 6 + $daysAgo)->toIso8601String(), 'punch' => 1];
        }

        CarbonImmutable::setTestNow($now);
        $machineLogs->ingest($machine, array_values(array_filter($scans, fn (array $scan): bool => CarbonImmutable::parse($scan['timestamp'])->isPast())));

        $security->recordManually($yusuf, [
            'check_in_at' => $now->subDays(2)->setTime(7, 55)->toDateTimeString(),
            'check_out_at' => $now->subDays(2)->setTime(17, 0)->toDateTimeString(),
            'note' => 'HP petugas mati, dikonfirmasi komandan regu',
        ], $hrd);

        if ($now->isAfter($now->setTime(7, 58))) {
            CarbonImmutable::setTestNow($now->setTime(7, 58));
            $security->clockByGps($slamet, 'in', (float) $branch->latitude, (float) $branch->longitude + 0.0003, 12);
        }
    }

    /**
     * Jadwal jaga dan buku serah terima: Slamet jadi Danru, shift security 12 jam, barang pos seperti di buku mutasi,
     * lalu rantai serah terima jaga malam (Bambang) ke jaga pagi (Slamet dan Yusuf). Bambang punya akun agar bisa
     * dicoba menerima tugas dengan login GAS-0145.
     */
    private function securityHandovers(SecurityHandoverService $handovers, User $hrd, CarbonImmutable $now): void
    {
        $day = Shift::query()->firstOrCreate(['name' => 'Security Pagi'], [
            'start_time' => '08:00', 'end_time' => '20:00', 'break_minutes' => 0, 'late_tolerance_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5, 6, 7], 'is_security' => true, 'is_active' => true,
        ]);
        $night = Shift::query()->firstOrCreate(['name' => 'Security Malam'], [
            'start_time' => '20:00', 'end_time' => '08:00', 'break_minutes' => 0, 'late_tolerance_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5, 6, 7], 'is_security' => true, 'is_active' => true,
        ]);

        foreach ([['Buku mutasi', '3'], ['HT - Charger HT', '2 - 2'], ['Kartu visitor', '5'], ['Lampu lalin', '2'], ['Senter', '3'], ['Jas hujan - payung', '1 - 1']] as $index => [$name, $quantity]) {
            SecurityPostItem::query()->firstOrCreate(['name' => $name], ['quantity' => $quantity, 'sort' => $index + 1]);
        }

        $slamet = SecurityGuard::query()->where('guard_code', 'GAS-0112')->sole();
        $bambang = SecurityGuard::query()->where('guard_code', 'GAS-0145')->sole();
        $yusuf = SecurityGuard::query()->where('guard_code', 'GAS-0150')->sole();
        $slamet->update(['is_squad_leader' => true]);
        app(SecurityAttendanceService::class)->createLogin($bambang, 'bambang@demo.cemerlang.test', 'password', $hrd);

        foreach (range(0, 13) as $offset) {
            $date = $now->startOfWeek()->addDays($offset);
            $handovers->setSchedule($slamet, $date, $day, $hrd);
            $handovers->setSchedule($yusuf, $date, $day, $hrd);
            $handovers->setSchedule($bambang, $date, $night, $hrd);
        }

        if (SecurityHandover::query()->exists()) {
            return;
        }

        $at = fn (CarbonImmutable $date, string $time): CarbonImmutable => $date->setTimeFromTimeString($time);
        $dayDate = $now->isAfter($at($now->startOfDay(), '08:30')) ? $now->startOfDay() : $now->subDay()->startOfDay();
        $nightDate = $dayDate->subDay();

        CarbonImmutable::setTestNow($at($nightDate, '19:55'));
        $nightLog = $handovers->start($bambang->user, $night, $nightDate, [$bambang->id]);
        $nightLog->update(['items' => collect($nightLog->items)->map(fn (array $item): array => $item['name'] === 'Lampu lalin' ? [...$item, 'condition' => 'rusak', 'note' => 'Pecah'] : $item)->all()]);

        CarbonImmutable::setTestNow($at($dayDate, '07:40'));
        foreach ([[$nightDate, '20:00', 'Menerima tugas dan tanggung jawab dari petugas pagi dengan situasi area aman kondusif.'], [$nightDate, '22:00', 'Patroli malam area PT, situasi aman kondusif, nihil temuan negatif.'], [$dayDate, '00:09', 'Patroli malam area PT, situasi aman kondusif, nihil temuan negatif.'], [$dayDate, '04:09', 'Patroli pagi area PT, situasi aman kondusif.'], [$dayDate, '07:38', 'Patroli menjelang serah terima tugas jaga, situasi area aman kondusif.']] as [$date, $time, $text]) {
            $handovers->addEntry($nightLog, $bambang->user, $at($date, $time), $text);
        }
        $handovers->handOver($nightLog, $bambang->user, 'Situasi area aman kondusif, nihil temuan negatif. Lampu lalin 2 pecah.');

        CarbonImmutable::setTestNow($at($dayDate, '07:58'));
        $dayLog = $handovers->receive($nightLog, $slamet->user, $day, $dayDate, [$slamet->id, $yusuf->id], 'HT dan charger lengkap.');

        foreach ([['09:05', 'Pengecekan kantor operasional, terpantau aman. Lanjut penyiraman tanaman.'], ['10:08', 'Patroli awal, situasi area aman.'], ['12:08', 'Situasi area di siang hari aman kondusif.'], ['14:02', 'Patroli area, situasi aman kondusif.'], ['16:06', 'Patroli area, situasi dan kondisi area aman terkendali.'], ['19:30', 'Menjelang serah terima tugas jaga, situasi area aman kondusif, nihil temuan negatif.']] as [$time, $text]) {
            if ($at($dayDate, $time)->isAfter($now)) {
                return;
            }

            CarbonImmutable::setTestNow($at($dayDate, $time)->addMinute());
            $handovers->addEntry($dayLog, $slamet->user, $at($dayDate, $time), $text);
        }

        CarbonImmutable::setTestNow($at($dayDate, '19:40'));
        $handovers->handOver($dayLog, $slamet->user, 'Situasi area aman kondusif, nihil temuan negatif.');

        if ($now->isAfter($at($dayDate, '19:58'))) {
            CarbonImmutable::setTestNow($at($dayDate, '19:58'));
            $handovers->receive($dayLog, $bambang->user, $night, $dayDate, [$bambang->id], null);
        }
    }

    /**
     * Kendaraan supplier: truk kertas pagi tadi sudah keluar, motor kurir tinta masih di dalam.
     */
    private function supplierVehicles(SupplierVehicleService $suppliers, CarbonImmutable $now): void
    {
        $guard = User::query()->where('email', 'slamet@demo.cemerlang.test')->sole();
        $morning = $now->startOfDay()->setTime(8, 40);
        $morning = $now->isBefore($morning->addHours(2)) ? $morning->subDay() : $morning;

        if (SupplierVehicleCheck::query()->exists()) {
            return;
        }

        CarbonImmutable::setTestNow($morning);
        $truck = $suppliers->arrive([
            'vehicle_plate' => 'B 9123 TKL', 'vehicle_type' => GateVehicleType::Truck, 'driver_name' => 'Darto', 'supplier_name' => 'PT Kertas Nusantara',
            'goods' => 'Kertas karton 20 bal', 'delivery_note_number' => 'SJ-KN-0912',
        ], [UploadedFile::fake()->image('surat-jalan.jpg', 800, 600)], $guard);
        CarbonImmutable::setTestNow($morning->addMinutes(55));
        $suppliers->depart($truck, $guard, 'Barang diterima gudang');

        CarbonImmutable::setTestNow($morning->addMinutes(80));
        $suppliers->arrive([
            'vehicle_plate' => 'B 4521 KJT', 'vehicle_type' => GateVehicleType::Motorcycle, 'driver_name' => 'Rudi', 'supplier_name' => 'CV Warna Tinta',
            'goods' => 'Sampel tinta 3 botol',
        ], [], $guard);
    }

    /**
     * Kunjungan customer: satu diisi lewat form website untuk besok, satu dicatat HRD dan sudah datang hari ini.
     */
    /**
     * Contoh laporan kunjungan teknisi cat dan tinta, supaya cetakan formulirnya bisa langsung dicoba.
     */
    private function technicianReports(TechnicianReportService $reports, callable $person, CarbonImmutable $now): void
    {
        $paint = $person('DEMO015');
        $reports->create($paint, $paint->user, [
            'form' => 'cat',
            'visit_date' => $now->subDay()->toDateString(),
            'customer_name' => 'PT Sinar Logistik Indonesia',
            'contact_person' => 'Bpk. Hendro (Kepala Gudang)',
            'address' => 'Jl. Raya Serang Km 18, Cikupa, Tangerang',
            'phone' => '0812 8899 1020',
            'sales_name' => 'Agus Salim',
            'topic' => 'Trial cat lantai epoxy area loading dock',
            'purposes' => ['trial', 'supervisi'],
            'details' => [
                'sj_no' => 'SJ/2611/0457', 'sps_no' => 'SPS-0192', 'visco_base' => '95 KU', 'sg' => '1,42', 'nv' => '68%', 'gloss' => '88',
                'fines' => '< 10 µ', 'concrete_test' => 'K-350', 'mc_floor' => '4%', 'thickness' => '300 µ', 'area' => '420 m²', 'color' => 'Abu-abu RAL 7035',
            ],
            'report' => "Lantai dibersihkan dan digerinda, retak kecil ditambal epoxy mortar.\nPrimer 1 lapis, lalu topcoat 2 lapis dengan roller.\nKelembapan lantai 4%, masih di bawah batas 5%.\nPengerjaan selesai pukul 15.30, area ditutup 24 jam.",
            'conclusion' => 'Hasil trial baik dan rata. Customer setuju lanjut ke area gudang B (± 1.200 m²). Sales menyiapkan penawaran.',
            'customer_signer_name' => 'Hendro',
        ]);

        $ink = $person('DEMO016');
        $reports->create($ink, $ink->user, [
            'form' => 'tinta',
            'visit_date' => $now->toDateString(),
            'customer_name' => 'PT Kemasan Plastik Nusantara',
            'contact_person' => 'Ibu Sari (Supervisor Printing)',
            'sales_name' => 'Yusuf Hidayat / Lina Marlina',
            'topic' => 'Trial tinta gravure seri NT untuk kemasan snack, film OPP',
            'purposes' => ['trial'],
            'details' => [
                'machine' => 'Rotogravure 8 warna', 'speed' => '180 m/menit', 'film' => 'OPP 20 µ', 'ink_type' => 'NT Gravure',
                'foreman' => 'Pak Dedi', 'checker' => 'Mas Arif', 'time' => '09.00–12.30', 'running_meter' => '6.500 m',
                'lot_medium' => 'MD-2611-07', 'lot_hardener' => '-', 'solvent' => 'Toluene : MEK 7:3',
                'units' => [
                    ['unit' => 'Putih', 'temp' => '27', 'viscosity' => '16"', 'solvent_reducer' => '10%', 'pressure_furnish_roll' => '2', 'pressure_doctor_blade' => '2,5', 'pressure_impression_roll' => '3', 'batch_number' => 'NT-W-2611'],
                    ['unit' => 'Kuning', 'temp' => '27', 'viscosity' => '15"', 'solvent_reducer' => '12%', 'pressure_furnish_roll' => '2', 'pressure_doctor_blade' => '2,5', 'pressure_impression_roll' => '3', 'batch_number' => 'NT-Y-2608'],
                    ['unit' => 'Merah', 'temp' => '28', 'viscosity' => '15"', 'solvent_reducer' => '12%', 'pressure_furnish_roll' => '2', 'pressure_doctor_blade' => '2,5', 'pressure_impression_roll' => '3', 'batch_number' => 'NT-M-2610'],
                    ['unit' => 'Biru', 'temp' => '28', 'viscosity' => '16"', 'solvent_reducer' => '10%', 'pressure_furnish_roll' => '2', 'pressure_doctor_blade' => '2,5', 'pressure_impression_roll' => '3', 'batch_number' => 'NT-C-2609'],
                    ['unit' => 'Hitam', 'temp' => '28', 'viscosity' => '17"', 'solvent_reducer' => '8%', 'pressure_furnish_roll' => '2', 'pressure_doctor_blade' => '2,5', 'pressure_impression_roll' => '3', 'batch_number' => 'NT-K-2611'],
                ],
            ],
            'report' => "Trial berjalan 6.500 m tanpa berhenti. Warna sesuai standar customer (ΔE < 2).\nAdhesi tape test OK, tidak ada blocking setelah digulung.\nPutih sedikit tipis di awal, viskositas dinaikkan ke 16\" dan hasil membaik.\nCustomer minta trial lanjutan untuk film PET minggu depan.",
        ]);
    }

    private function guestVisits(GuestVisitService $visits, User $hrd, CarbonImmutable $now): void
    {
        if (GuestVisit::query()->exists()) {
            return;
        }

        $visits->submitFromWeb([
            'visitor_name' => 'Linda Wijaya', 'company_name' => 'PT Kemasan Prima', 'phone' => '0812-9988-7766', 'email' => 'linda@kemasanprima.test',
            'visitor_count' => 2, 'host_name' => 'Bagian Purchasing', 'visit_date' => $now->addDay()->toDateString(), 'visit_time' => '10:30',
            'purpose' => 'Presentasi produk kemasan karton', 'vehicle_plate' => 'B 1771 KPR',
        ], '127.0.0.1');

        $today = $visits->record([
            'visitor_name' => 'Budi Hartono', 'company_name' => 'CV Maju Printing', 'phone' => '0813 4455 6677', 'visitor_count' => 3,
            'host_name' => 'Pak Andi (Manager Tinta)', 'visit_date' => $now->toDateString(), 'visit_time' => '09:00',
            'purpose' => 'Negosiasi harga tinta untuk kuartal depan', 'internal_note' => 'Siapkan ruang meeting lantai 2',
        ], $hrd);
        $visits->changeStatus($today, GuestVisitStatus::Arrived, $hrd);
    }

    /**
     * Pos security hari ini: sales dinas luar (izin cocok, masih di luar), truk pengiriman dengan surat jalan (sudah kembali),
     * dan teknisi yang keluar tanpa izin di sistem (HRD diberi tahu).
     */
    private function gatePasses(GatePassService $gate, callable $person, CarbonImmutable $now): void
    {
        $guard = User::query()->where('email', 'slamet@demo.cemerlang.test')->sole();
        $sales = $person('DEMO008');
        $photo = fn (string $name): UploadedFile => UploadedFile::fake()->image($name, 800, 600);

        EmployeeRequest::query()->create([
            'code' => DocumentNumbering::prefix(RequestKind::FieldDuty->value).'/'.$now->format('Ym').'/0901',
            'employee_id' => $sales->id,
            'kind' => RequestKind::FieldDuty,
            'start_date' => $now->toDateString(),
            'end_date' => $now->toDateString(),
            'days' => 1,
            'reason' => 'Kunjungan toko cat area Cikarang',
            'status' => RequestStatus::Approved,
            'created_by_user_id' => $sales->user?->id,
            'decided_at' => $now->setTime(7, 30),
        ]);

        CarbonImmutable::setTestNow($now->setTime(8, 40));
        $delivery = $gate->checkOut([
            'kind' => GatePassKind::Delivery->value, 'person_name' => 'Sopir Andi (ekspedisi)', 'vehicle_type' => GateVehicleType::Truck->value,
            'is_company_vehicle' => true, 'vehicle_plate' => 'B 9001 KJA', 'driver_name' => 'Andi', 'delivery_note_number' => 'SJ/2026/0451',
            'destination' => 'Toko Sinar Jaya, Bekasi', 'purpose' => 'Kirim pesanan tinta', 'goods' => '40 pail tinta hitam 20 L',
        ], ['cabin' => $photo('bak-truk.jpg'), 'delivery_note' => $photo('surat-jalan.jpg')], $guard);

        CarbonImmutable::setTestNow($now->setTime(9, 5));
        $gate->checkOut([
            'kind' => GatePassKind::FieldDuty->value, 'employee_id' => $sales->id, 'vehicle_type' => GateVehicleType::Motorcycle->value,
            'vehicle_plate' => 'B 3321 TTA', 'destination' => 'Toko cat area Cikarang', 'purpose' => 'Kunjungan toko dan penawaran produk',
        ], ['person' => $photo('sales.jpg')], $guard);

        CarbonImmutable::setTestNow($now->setTime(10, 15));
        $errand = $gate->checkOut([
            'kind' => GatePassKind::Permission->value, 'employee_id' => $person('DEMO010')->id, 'vehicle_type' => GateVehicleType::None->value,
            'destination' => 'Toko bangunan depan', 'purpose' => 'Beli baut untuk mesin mixer',
        ], [], $guard);

        if ($now->isAfter($now->setTime(11, 0))) {
            CarbonImmutable::setTestNow($now->setTime(10, 50));
            $gate->checkIn($errand, $guard, 'Membawa 1 kantong baut', []);
        }

        if ($now->isAfter($now->setTime(14, 0))) {
            CarbonImmutable::setTestNow($now->setTime(13, 30));
            $gate->checkIn($delivery, $guard, 'Bak kosong, surat jalan sudah ditandatangani toko', ['cabin' => $photo('bak-kembali.jpg')]);
        }
    }

    /**
     * Contoh untuk Pantauan Sales: Lina (Sales Industri) berkunjung ke pabrik, Agus (Sales Retail) punya janji tindak lanjut yang terlambat.
     */
    private function salesTeamVisits(callable $person, CustomerVisitService $visits, CarbonImmutable $now): void
    {
        $record = function (Employee $employee, CarbonImmutable $at, array $data) use ($visits): void {
            CarbonImmutable::setTestNow($at);
            $visits->record($employee, $employee->user, [
                'contact_person' => null, 'store_code' => null, 'reference_no' => null, 'next_action' => null, 'follow_up_on' => null,
                'accuracy_m' => 10, 'is_mock' => false, 'captured_at' => $at->subMinute()->toIso8601String(),
                ...$data,
            ], UploadedFile::fake()->image('foto-kunjungan.jpg', 800, 600), self::DEVICE_ID);
        };
        $lina = $person('DEMO012');
        $agus = $person('DEMO008');

        $record($agus, $now->subDays(5)->setTime(10, 20), [
            'category' => VisitCategory::SalesRetail->value, 'activities' => [VisitActivity::NewStoreFollowUp->value],
            'customer_name' => 'Toko Cat Makmur', 'address' => 'Jl. Raya Serang KM 5, Tangerang', 'contact_person' => 'Bu Siti',
            'outcome' => VisitOutcome::NeedsFollowUp->value, 'notes' => 'Tertarik tinta warna, minta daftar harga.',
            'next_action' => 'Kirim daftar harga dan sampel', 'follow_up_on' => $now->subDays(2)->toDateString(),
            'latitude' => -6.1889, 'longitude' => 106.5921,
        ]);

        $record($lina, $now->subDays(1)->setTime(13, 30), [
            'category' => VisitCategory::SalesIndustry->value, 'activities' => [VisitActivity::Order->value],
            'customer_name' => 'PT Kemasan Prima', 'address' => 'Kawasan Industri Jatake, Tangerang',
            'outcome' => VisitOutcome::Ordered->value, 'notes' => 'PO tinta flexo 2 drum.', 'latitude' => -6.2093, 'longitude' => 106.5604,
        ]);

        if ($now->isAfter($now->setTime(9, 45))) {
            $record($lina, $now->setTime(9, 40), [
                'category' => VisitCategory::SalesIndustry->value, 'activities' => [VisitActivity::Complaint->value],
                'customer_name' => 'PT Plastindo Jaya', 'address' => 'Kawasan Industri Cikupa Mas, Tangerang', 'contact_person' => 'Pak Yanto (Produksi)',
                'outcome' => VisitOutcome::TechnicalService->value, 'notes' => 'Warna cetak belang, teknisi tinta dijadwalkan besok.',
                'next_action' => 'Teknisi tinta cek mesin cetak', 'follow_up_on' => $now->addDay()->toDateString(),
                'latitude' => -6.2310, 'longitude' => 106.5235,
            ]);
        }
    }

    private function visit(Employee $sales, CustomerVisitService $visits, CarbonImmutable $now): void
    {
        $visits->record($sales, $sales->user, [
            'category' => VisitCategory::SalesRetail->value,
            'activities' => [VisitActivity::Collection->value, VisitActivity::Order->value],
            'customer_name' => 'Toko Sinar Jaya',
            'address' => 'Jl. Merdeka No. 12, Tangerang',
            'contact_person' => 'Pak Hendra',
            'store_code' => 'SJ-001',
            'reference_no' => null,
            'outcome' => VisitOutcome::Ordered->value,
            'notes' => 'Tagihan bulan lalu dibayar, order 20 dus tinta hitam.',
            'next_action' => null,
            'follow_up_on' => null,
            'latitude' => -6.1772,
            'longitude' => 106.6299,
            'accuracy_m' => 8,
            'is_mock' => false,
            'captured_at' => $now->subMinute()->toIso8601String(),
        ], UploadedFile::fake()->image('foto-toko.jpg', 800, 600), self::DEVICE_ID);
    }

    /**
     * Contoh KPI di setiap departemen dengan target dan realisasi 6 bulan terakhir, supaya Laporan Departemen langsung berisi grafik.
     * Realisasi bulan berjalan sengaja baru diisi sebagian departemen (seperti kenyataan: Kepala mengisi di akhir bulan).
     */
    private function departmentKpis(User $director, CarbonImmutable $now): void
    {
        $library = app(DepartmentKpiLibrary::class);
        $departments = Department::query()->where('is_active', true)->orderBy('id')->get();
        $special = [
            'Omzet penjualan' => 450_000_000, 'Omzet perusahaan' => 2_500_000_000, 'Hasil produksi' => 42_000, 'Produk reject' => 2.5,
            'Karyawan keluar (turnover)' => 2, 'Piutang lewat 60 hari' => 40_000_000, 'Downtime mesin' => 16, 'Rata-rata waktu uji' => 24,
            'Rata-rata waktu respon' => 8, 'Komplain mutu dari customer' => 3, 'Laporan bulanan selesai' => 7, 'Customer baru' => 6,
            'Pelatihan terlaksana' => 2, 'Margin laba kotor' => 28, 'Karyawan hadir tepat waktu' => 90, 'Hari alpa' => 2,
            'Jam lembur' => 40, 'Kunjungan customer' => 6, 'Kunjungan dapat order' => 2, 'Laporan kunjungan teknisi' => 2,
        ];

        foreach ($departments as $index => $department) {
            $library->apply($department);
            // Tiap departemen punya "watak" sendiri: ada yang konsisten di atas target, ada yang tertinggal.
            $level = [1.06, 0.97, 0.86, 1.02, 0.74, 1.1, 0.92, 0.99, 0.81, 1.04][$index % 10];
            $filledThisMonth = $index % 3 !== 2;

            foreach (DepartmentKpi::query()->where('department_id', $department->id)->get() as $kpi) {
                $higher = $kpi->direction === KpiDirection::Higher;
                $base = $special[$kpi->name] ?? match (true) {
                    $kpi->unit === '%' => $higher ? 95 : 3,
                    $kpi->unit === 'Rp' => $higher ? 150_000_000 : 20_000_000,
                    default => $higher ? 20 : 5,
                };

                foreach (range(5, 0) as $back) {
                    $period = $now->startOfMonth()->subMonthsNoOverflow($back);
                    $wave = sin(($back + $kpi->id) * 1.3) * 0.06 + (5 - $back) * 0.008;
                    $factor = max(0.5, $level + $wave);
                    $target = $kpi->unit === '%' && $higher ? min(100, $base) : $base * (1 + (5 - $back) * 0.01);
                    $actual = $higher ? $target * $factor : $target / $factor;

                    if ($kpi->unit === '%' && $higher) {
                        $actual = min(100, $actual);
                    }

                    $round = fn (float $value): float => match (true) {
                        $kpi->unit === 'Rp' => round($value, -6),
                        $kpi->unit === '%' => round($value, 1),
                        default => max(1, round($value)),
                    };

                    DepartmentKpiValue::query()->updateOrCreate(
                        ['department_kpi_id' => $kpi->id, 'period' => $period->toDateString()],
                        [
                            'target' => $round($target),
                            'target_set_by_user_id' => $director->id,
                            'actual' => $kpi->source->isAutomatic() || ($back === 0 && ! $filledThisMonth) ? null : $round($actual),
                            'note' => ! $kpi->source->isAutomatic() && $back === 0 && $filledThisMonth && $factor < 0.8 ? 'Bahan baku datang terlambat dari supplier, sudah dijadwalkan ulang.' : null,
                            'actual_filled_by_user_id' => $kpi->source->isAutomatic() ? null : $director->id,
                            'actual_filled_at' => $kpi->source->isAutomatic() ? null : $period->endOfMonth(),
                        ],
                    );
                }
            }
        }
    }
}
