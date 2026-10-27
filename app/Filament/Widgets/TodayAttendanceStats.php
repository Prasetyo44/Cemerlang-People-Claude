<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan absensi hari ini: HRD melihat semua karyawan, atasan melihat timnya.
 */
class TodayAttendanceStats extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected ?string $pollingInterval = '120s';

    protected function getStats(): array
    {
        $user = auth()->user();
        $employeeIds = $user->isHrd() ? null : $user->visibleEmployeeIds();

        $employees = Employee::query()->where('is_active', true)->when($employeeIds !== null, fn ($query) => $query->whereKey($employeeIds));
        $today = Attendance::query()->whereDate('work_date', today())->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds));

        $statusCounts = $today->clone()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (AttendanceStatus ...$statuses): int => collect($statuses)->sum(fn (AttendanceStatus $status): int => (int) ($statusCounts[$status->value] ?? 0));

        $present = $count(AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty);
        $away = $count(AttendanceStatus::Leave, AttendanceStatus::Permission, AttendanceStatus::Sick);
        $notYet = max(0, $employees->count() - $today->count());
        $pendingApprovals = ApprovalInbox::pendingStepsFor($user)->count();

        return [
            Stat::make('Hadir hari ini', $present)
                ->description($count(AttendanceStatus::Late).' terlambat')
                ->color('success')
                ->url(AttendanceResource::getUrl('index')),
            Stat::make('Cuti / izin / sakit', $away)->color('info'),
            Stat::make('Belum absen', $notYet)->description('Dari '.$employees->count().' karyawan aktif')->color('gray'),
            Stat::make('Menunggu persetujuan Anda', $pendingApprovals)
                ->color($pendingApprovals > 0 ? 'warning' : 'gray')
                ->url(ApprovalInbox::getUrl()),
        ];
    }
}
