<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveCategory;
use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\LeaveBalance;
use App\Models\OvertimeParticipant;
use App\Models\Reimbursement;
use App\Models\SecurityAttendance;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan Excel untuk HRD/Direksi/Finance: kehadiran, cuti, lembur, dan reimbursement dalam satu rentang tanggal,
 * bisa dibatasi ke satu departemen. Setiap laporan berupa beberapa sheet yang siap dibuka di Excel.
 */
class ReportExport
{
    public const ATTENDANCE = 'kehadiran';

    public const LEAVE = 'cuti';

    public const OVERTIME = 'lembur';

    public const REIMBURSEMENT = 'reimbursement';

    public const SECURITY = 'security';

    /**
     * Kode singkat per status untuk rekap bulanan, sama seperti di aplikasi lama.
     */
    public const ATTENDANCE_CODES = [
        'hadir' => 'H',
        'terlambat' => 'T',
        'cuti' => 'C',
        'izin' => 'I',
        'sakit' => 'S',
        'dinas_luar' => 'D',
        'alpa' => 'A',
        'libur' => 'L',
    ];

    public function __construct(private XlsxWriter $writer, private WorkCalendar $calendar) {}

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::ATTENDANCE => 'Rekap kehadiran',
            self::LEAVE => 'Cuti, izin, sakit & saldo cuti',
            self::OVERTIME => 'Lembur & uang makan',
            self::REIMBURSEMENT => 'Reimbursement',
            self::SECURITY => 'Absensi security pihak ketiga',
        ];
    }

    /**
     * @return string Path file .xlsx sementara
     */
    public function write(string $report, CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId = null): string
    {
        return $this->writer->write($this->sheets($report, $start, $end, $departmentId));
    }

    public function fileName(string $report, CarbonImmutable $start, CarbonImmutable $end): string
    {
        return sprintf('Laporan-%s-%s_%s.xlsx', ucfirst($report), $start->format('Ymd'), $end->format('Ymd'));
    }

    /**
     * @return array<string, list<list<string|int|float|null>>>
     */
    public function sheets(string $report, CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId = null): array
    {
        $start = $start->startOfDay();
        $end = $end->startOfDay();

        return match ($report) {
            self::ATTENDANCE => $this->attendance($start, $end, $departmentId),
            self::LEAVE => $this->leave($start, $end, $departmentId),
            self::OVERTIME => $this->overtime($start, $end, $departmentId),
            self::REIMBURSEMENT => $this->reimbursement($start, $end, $departmentId),
            self::SECURITY => $this->security($start, $end),
        };
    }

    /**
     * @return array<string, list<list<string|int|float|null>>>
     */
    private function attendance(CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId): array
    {
        $dates = array_map(fn ($date): CarbonImmutable => CarbonImmutable::instance($date), iterator_to_array(CarbonPeriod::create($start, $end)));
        $employees = $this->employees($start, $end, $departmentId)->load('shift');
        $attendances = Attendance::query()
            ->whereIn('employee_id', $employees->modelKeys())
            ->whereDate('work_date', '>=', $start)
            ->whereDate('work_date', '<=', $end)
            ->orderBy('work_date')
            ->get();
        $byEmployeeDate = $attendances->keyBy(fn (Attendance $attendance): string => $attendance->employee_id.':'.$attendance->work_date->toDateString());
        $codes = array_values(array_unique(self::ATTENDANCE_CODES));

        $summary = [[...['NIK', 'Nama', 'Departemen'], ...array_map(fn (CarbonImmutable $date): string => $date->format('j'), $dates), ...$codes, 'Total terlambat (menit)']];

        foreach ($employees as $employee) {
            $workDays = array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $this->calendar->workDays($employee, $start, $end));
            $counts = array_fill_keys($codes, 0);
            $lateMinutes = 0;
            $cells = [];

            foreach ($dates as $date) {
                $attendance = $byEmployeeDate->get($employee->id.':'.$date->toDateString());

                if ($attendance !== null) {
                    $code = self::ATTENDANCE_CODES[$attendance->status->value];
                    $lateMinutes += $attendance->late_minutes;
                } elseif ($date->lessThan($employee->join_date) || $date->greaterThanOrEqualTo(today())) {
                    $code = '';
                } else {
                    $code = in_array($date->toDateString(), $workDays, true) ? 'A' : 'L';
                }

                if ($code !== '') {
                    $counts[$code]++;
                }

                $cells[] = $code;
            }

            $summary[] = [$employee->nik, $employee->name, $employee->department?->name, ...$cells, ...array_values($counts), $lateMinutes];
        }

        $detail = [['Tanggal', 'NIK', 'Nama', 'Departemen', 'Status', 'Masuk', 'Pulang', 'Sumber masuk', 'Sumber pulang', 'Terlambat (menit)', 'Catatan']];
        $employeesById = $employees->keyBy('id');

        foreach ($attendances as $attendance) {
            $employee = $employeesById->get($attendance->employee_id);
            $detail[] = [
                $attendance->work_date->format('d/m/Y'), $employee->nik, $employee->name, $employee->department?->name,
                $attendance->status->getLabel(), $attendance->check_in_at?->format('H:i'), $attendance->check_out_at?->format('H:i'),
                $attendance->check_in_source?->getLabel(), $attendance->check_out_source?->getLabel(), $attendance->late_minutes, $attendance->note,
            ];
        }

        $legend = [['Kode', 'Arti']];

        foreach (self::ATTENDANCE_CODES as $status => $code) {
            $legend[] = [$code, AttendanceStatus::from($status)->getLabel()];
        }

        $legend[] = ['(kosong)', 'Belum bergabung, atau hari ini/mendatang yang belum ada absensinya'];
        $legend[] = ['', 'Hari kerja yang sudah lewat tanpa absen dan tanpa pengajuan dihitung A (alpa).'];
        $legend[] = [];
        $legend[] = ['Periode', $this->periodLabel($start, $end)];
        $legend[] = ['Dicetak', now()->translatedFormat('j F Y H:i')];

        return ['Rekap' => $summary, 'Detail' => $detail, 'Keterangan' => $legend];
    }

    /**
     * @return array<string, list<list<string|int|float|null>>>
     */
    private function leave(CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId): array
    {
        $employees = $this->employees($start, $end, $departmentId);
        $absenceKinds = array_map(fn (LeaveCategory $category): RequestKind => $category->requestKind(), LeaveCategory::cases());

        $requests = [['No. pengajuan', 'NIK', 'Nama', 'Departemen', 'Jenis', 'Mulai', 'Selesai', 'Hari kerja', 'Status', 'Keterangan']];
        $rows = EmployeeRequest::query()
            ->with(['employee.department', 'leaveType'])
            ->whereIn('employee_id', $employees->modelKeys())
            ->whereIn('kind', $absenceKinds)
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->orderBy('start_date')
            ->get();

        foreach ($rows as $request) {
            $requests[] = [
                $request->code, $request->employee->nik, $request->employee->name, $request->employee->department?->name,
                $request->leaveType?->name ?? $request->kind->getLabel(), $request->start_date->format('d/m/Y'), $request->end_date->format('d/m/Y'),
                $request->days, $request->status->getLabel(), $request->reason,
            ];
        }

        $year = $end->year;
        $balances = LeaveBalance::query()->where('year', $year)->whereIn('employee_id', $employees->modelKeys())->get()->keyBy('employee_id');
        $saldo = [['NIK', 'Nama', 'Departemen', 'Hak cuti', 'Sisa tahun lalu', 'Terpakai', 'Sisa']];

        foreach ($employees as $employee) {
            $balance = $balances->get($employee->id);
            $saldo[] = [
                $employee->nik, $employee->name, $employee->department?->name,
                $balance?->entitled_days ?? 0, $balance?->carried_over_days ?? 0, $balance?->used_days ?? 0, $balance?->remainingDays() ?? 0,
            ];
        }

        return ['Pengajuan' => $requests, "Saldo Cuti {$year}" => $saldo];
    }

    /**
     * @return array<string, list<list<string|int|float|null>>>
     */
    private function overtime(CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId): array
    {
        $participants = OvertimeParticipant::query()
            ->join('overtime_requests', 'overtime_requests.id', '=', 'overtime_participants.overtime_request_id')
            ->where('overtime_requests.status', RequestStatus::Approved)
            ->whereNull('overtime_requests.deleted_at')
            ->whereDate('overtime_requests.work_date', '>=', $start)
            ->whereDate('overtime_requests.work_date', '<=', $end)
            ->when($departmentId !== null, fn (Builder $query) => $query->whereHas('employee', fn (Builder $query) => $query->where('department_id', $departmentId)))
            ->orderBy('overtime_requests.work_date')
            ->select('overtime_participants.*')
            ->with(['employee.department', 'overtimeRequest'])
            ->get();

        $detail = [['Tanggal', 'No. SPL', 'NIK', 'Nama', 'Departemen', 'Jenis', 'Pekerjaan', 'Menit aktual', 'Jam dibayar', 'Pengali', 'Uang makan', 'Hasil', 'Catatan']];

        foreach ($participants as $participant) {
            $request = $participant->overtimeRequest;
            $detail[] = [
                $request->work_date->format('d/m/Y'), $request->code, $participant->employee->nik, $participant->employee->name,
                $participant->employee->department?->name, $request->timing->getLabel(), $request->work_description,
                $participant->actual_minutes, $participant->paid_hours, $participant->multiplier, $participant->meal_allowance,
                $participant->result?->getLabel(), $participant->calculation_note,
            ];
        }

        $perEmployee = [['NIK', 'Nama', 'Departemen', 'Jumlah SPL', 'Total menit', 'Total jam dibayar', 'Total uang makan']];

        foreach ($participants->groupBy('employee_id') as $rows) {
            $employee = $rows->first()->employee;
            $perEmployee[] = [
                $employee->nik, $employee->name, $employee->department?->name, $rows->count(),
                (int) $rows->sum('actual_minutes'), (int) $rows->sum('paid_hours'), (int) $rows->sum('meal_allowance'),
            ];
        }

        return ['Per Karyawan' => $perEmployee, 'Detail' => $detail];
    }

    /**
     * @return array<string, list<list<string|int|float|null>>>
     */
    private function reimbursement(CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId): array
    {
        $reimbursements = Reimbursement::query()
            ->with(['employee.department', 'items'])
            ->whereDate('created_at', '>=', $start)
            ->whereDate('created_at', '<=', $end)
            ->when($departmentId !== null, fn (Builder $query) => $query->whereHas('employee', fn (Builder $query) => $query->where('department_id', $departmentId)))
            ->orderBy('created_at')
            ->get();

        $summary = [['No.', 'Diajukan', 'NIK', 'Nama', 'Departemen', 'Keperluan', 'Total', 'Status', 'Pembayaran', 'Tgl bayar', 'Referensi']];
        $items = [['No.', 'NIK', 'Nama', 'Tanggal nota', 'Keterangan', 'Jumlah']];

        foreach ($reimbursements as $reimbursement) {
            $employee = $reimbursement->employee;
            $summary[] = [
                $reimbursement->code, $reimbursement->created_at->format('d/m/Y'), $employee->nik, $employee->name, $employee->department?->name,
                $reimbursement->purpose, $reimbursement->total_amount, $reimbursement->status->getLabel(), $reimbursement->payment_status?->getLabel(),
                $reimbursement->paid_on?->format('d/m/Y'), $reimbursement->payment_reference,
            ];

            foreach ($reimbursement->items as $item) {
                $items[] = [$reimbursement->code, $employee->nik, $employee->name, $item->expense_date->format('d/m/Y'), $item->description, $item->amount];
            }
        }

        return ['Reimbursement' => $summary, 'Rincian Nota' => $items];
    }

    /**
     * Rekap jaga per petugas untuk mencocokkan tagihan vendor. Tidak tergantung departemen karena petugas bukan karyawan.
     *
     * @return array<string, list<list<string|int|float|null>>>
     */
    private function security(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $attendances = SecurityAttendance::query()
            ->with('securityGuard')
            ->whereDate('work_date', '>=', $start)
            ->whereDate('work_date', '<=', $end)
            ->orderBy('check_in_at')
            ->get();

        $detail = [['Tanggal', 'ID petugas', 'Nama', 'Vendor', 'Masuk', 'Pulang', 'Lama jaga (jam)', 'Terlambat (menit)', 'Sumber masuk', 'Sumber pulang', 'Catatan']];

        foreach ($attendances as $attendance) {
            $guard = $attendance->securityGuard;
            $detail[] = [
                $attendance->work_date->format('d/m/Y'), $guard->guard_code, $guard->name, $guard->vendor_name,
                $attendance->check_in_at->format('d/m/Y H:i'), $attendance->check_out_at?->format('d/m/Y H:i') ?? 'Tidak absen pulang',
                $attendance->workedMinutes() === null ? null : round($attendance->workedMinutes() / 60, 2), $attendance->late_minutes,
                $attendance->check_in_source->getLabel(), $attendance->check_out_source?->getLabel(), $attendance->note,
            ];
        }

        $perGuard = [['Vendor', 'ID petugas', 'Nama', 'Jumlah giliran jaga', 'Total jam', 'Kali terlambat', 'Total menit terlambat', 'Tidak absen pulang']];

        foreach ($attendances->sortBy(fn (SecurityAttendance $attendance): string => $attendance->securityGuard->vendor_name.'|'.$attendance->securityGuard->name)->groupBy('security_guard_id') as $rows) {
            $guard = $rows->first()->securityGuard;
            $perGuard[] = [
                $guard->vendor_name, $guard->guard_code, $guard->name, $rows->count(),
                round($rows->sum(fn (SecurityAttendance $attendance): int => $attendance->workedMinutes() ?? 0) / 60, 2),
                $rows->where('late_minutes', '>', 0)->count(), (int) $rows->sum('late_minutes'), $rows->whereNull('check_out_at')->count(),
            ];
        }

        return ['Per Petugas' => $perGuard, 'Detail' => $detail];
    }

    /**
     * Karyawan yang bekerja di dalam periode (termasuk yang resign di tengah periode).
     *
     * @return Collection<int, Employee>
     */
    private function employees(CarbonImmutable $start, CarbonImmutable $end, ?int $departmentId): Collection
    {
        return Employee::query()
            ->with('department')
            ->when($departmentId !== null, fn (Builder $query) => $query->where('department_id', $departmentId))
            ->whereDate('join_date', '<=', $end)
            ->where(fn (Builder $query) => $query->whereNull('resign_date')->orWhereDate('resign_date', '>=', $start))
            ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereNotNull('resign_date'))
            ->orderBy('name')
            ->get();
    }

    private function periodLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        return $start->translatedFormat('j F Y').' s.d. '.$end->translatedFormat('j F Y');
    }
}
