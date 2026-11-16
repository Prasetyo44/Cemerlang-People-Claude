<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Reimbursement;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan pribadi untuk setiap karyawan: absen hari ini, sisa cuti, kehadiran bulan ini, pengajuan yang masih diproses.
 */
class MyOverviewStats extends StatsOverviewWidget
{
    protected static ?int $sort = -3;

    protected int|string|array $columnSpan = 'full';

    /**
     * Dua kartu per baris di HP, empat di layar lebar.
     *
     * @var array<string, int>
     */
    protected int|array|null $columns = ['default' => 2, '@xl' => 4, '!@lg' => 4];

    protected ?string $heading = 'Ringkasan saya';

    public static function canView(): bool
    {
        return auth()->user()?->employee !== null;
    }

    protected function getStats(): array
    {
        /** @var Employee $employee */
        $employee = auth()->user()->employee->loadMissing('shift', 'leaveBalances');

        return [
            $this->todayStat($employee),
            $this->leaveStat($employee),
            $this->monthStat($employee),
            $this->pendingStat($employee),
        ];
    }

    private function todayStat(Employee $employee): Stat
    {
        $today = Attendance::query()->where('employee_id', $employee->id)->whereDate('work_date', today())->first();
        $shift = $employee->shift === null ? 'Belum ada shift' : $employee->shift->name.' · '.substr($employee->shift->start_time, 0, 5).'–'.substr($employee->shift->end_time, 0, 5);

        if ($today?->check_in_at === null) {
            $away = $today !== null && in_array($today->status, [AttendanceStatus::Leave, AttendanceStatus::Permission, AttendanceStatus::Sick, AttendanceStatus::Holiday], true);

            return Stat::make('Absen hari ini', $away ? $today->status->getLabel() : 'Belum absen')
                ->description($shift)
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color($away ? 'info' : 'gray')
                ->icon(Heroicon::OutlinedFingerPrint)
                ->extraAttributes(['class' => 'cp-stat-dark']);
        }

        return Stat::make('Absen hari ini', 'Masuk '.$today->check_in_at->format('H:i'))
            ->description($today->check_out_at !== null ? 'Pulang '.$today->check_out_at->format('H:i') : $shift)
            ->descriptionIcon($today->status === AttendanceStatus::Late ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle)
            ->color($today->status === AttendanceStatus::Late ? 'warning' : 'success')
            ->icon(Heroicon::OutlinedFingerPrint)
            ->extraAttributes(['class' => 'cp-stat-dark'])
            ->url(AttendanceResource::getUrl('index'));
    }

    private function leaveStat(Employee $employee): Stat
    {
        $balance = $employee->leaveBalances->firstWhere('year', now()->year);

        if ($balance === null) {
            return Stat::make('Sisa cuti '.now()->year, '–')->description('Jatah cuti belum diatur HRD')->icon(Heroicon::OutlinedCalendarDays)->color('gray');
        }

        $remaining = $balance->remainingDays();

        return Stat::make('Sisa cuti '.now()->year, self::days($remaining).' hari')
            ->description('Terpakai '.self::days($balance->used_days).' dari '.self::days($balance->entitled_days + $balance->carried_over_days).' hari')
            ->color($remaining <= 2 ? 'warning' : 'primary')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->extraAttributes(['class' => 'cp-stat-gold']);
    }

    private function monthStat(Employee $employee): Stat
    {
        $counts = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('work_date', [today()->startOfMonth(), today()])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $count = fn (AttendanceStatus ...$statuses): int => collect($statuses)->sum(fn (AttendanceStatus $status): int => (int) ($counts[$status->value] ?? 0));
        $late = $count(AttendanceStatus::Late);

        return Stat::make('Kehadiran '.now()->translatedFormat('F'), $count(AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty).' hari')
            ->description($late === 0 ? 'Tidak pernah terlambat' : $late.' kali terlambat')
            ->descriptionIcon($late === 0 ? Heroicon::OutlinedSparkles : Heroicon::OutlinedExclamationTriangle)
            ->color($late === 0 ? 'success' : 'warning')
            ->icon(Heroicon::OutlinedChartBar);
    }

    private function pendingStat(Employee $employee): Stat
    {
        $requests = EmployeeRequest::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending)->count();
        $claims = Reimbursement::query()->where('employee_id', $employee->id)->where('status', RequestStatus::Pending)->count();

        return Stat::make('Pengajuan saya diproses', $requests + $claims)
            ->description($requests + $claims === 0 ? 'Tidak ada yang menunggu' : "{$requests} cuti/izin · {$claims} reimbursement")
            ->color($requests + $claims > 0 ? 'warning' : 'gray')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->url(EmployeeRequestResource::getUrl('index'));
    }

    private static function days(float $days): string
    {
        return rtrim(rtrim(number_format($days, 1, ',', '.'), '0'), ',');
    }
}
