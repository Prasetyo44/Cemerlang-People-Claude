<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Filament\Pages\ApprovalInbox;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ringkasan absensi hari ini: HRD melihat semua karyawan, atasan melihat timnya. Karyawan tanpa bawahan tidak melihatnya.
 */
class TodayAttendanceStats extends StatsOverviewWidget
{
    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    /**
     * Dua kartu per baris di HP, empat di layar lebar.
     *
     * @var array<string, int>
     */
    protected int|array|null $columns = ['default' => 2, '@xl' => 4, '!@lg' => 4];

    protected ?string $pollingInterval = '120s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && self::scopeEmployeeIds($user) !== [];
    }

    /**
     * ID karyawan yang dirangkum, null berarti semua karyawan (HRD). Daftar kosong berarti tidak punya tim.
     *
     * @return list<int>|null
     */
    public static function scopeEmployeeIds(User $user): ?array
    {
        if ($user->isHrd()) {
            return null;
        }

        $ownId = $user->employee?->id;

        return array_values(array_filter($user->visibleEmployeeIds(), fn (int $id): bool => $id !== $ownId));
    }

    public function getHeading(): string
    {
        return auth()->user()->isHrd() ? 'Seluruh karyawan hari ini' : 'Tim Anda hari ini';
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $employeeIds = self::scopeEmployeeIds($user);

        $employees = Employee::query()->where('is_active', true)->when($employeeIds !== null, fn ($query) => $query->whereKey($employeeIds));
        $attendances = Attendance::query()->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds));
        $today = $attendances->clone()->whereDate('work_date', today());

        $statusCounts = $today->clone()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (AttendanceStatus ...$statuses): int => collect($statuses)->sum(fn (AttendanceStatus $status): int => (int) ($statusCounts[$status->value] ?? 0));

        $present = $count(AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty);
        $away = $count(AttendanceStatus::Leave, AttendanceStatus::Permission, AttendanceStatus::Sick);
        $notYet = max(0, $employees->count() - $today->count());
        $pendingApprovals = ApprovalInbox::pendingStepsFor($user)->count();

        return [
            Stat::make('Hadir', $present)
                ->description($count(AttendanceStatus::Late).' terlambat')
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->chart($this->presenceTrend($attendances))
                ->color('success')
                ->icon(Heroicon::OutlinedUserGroup)
                ->url(AttendanceResource::getUrl('index')),
            Stat::make('Cuti / izin / sakit', $away)->description('Tidak masuk dengan pengajuan')->color('info')->icon(Heroicon::OutlinedCalendarDays),
            Stat::make('Belum absen', $notYet)->description('Dari '.$employees->count().' karyawan aktif')->color('gray')->icon(Heroicon::OutlinedQuestionMarkCircle),
            Stat::make('Menunggu persetujuan Anda', $pendingApprovals)
                ->description($pendingApprovals > 0 ? 'Klik untuk memproses' : 'Semua sudah diproses')
                ->color($pendingApprovals > 0 ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->url(ApprovalInbox::getUrl()),
        ];
    }

    /**
     * Jumlah hadir per hari selama 14 hari terakhir, untuk grafik kecil di kartu "Hadir".
     *
     * @param  Builder<Attendance>  $attendances
     * @return list<int>
     */
    private function presenceTrend(Builder $attendances): array
    {
        $counts = $attendances->clone()
            ->whereBetween('work_date', [today()->subDays(13), today()])
            ->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late, AttendanceStatus::FieldDuty])
            ->selectRaw('date(work_date) as day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        return collect(range(13, 0))->map(fn (int $daysAgo): int => (int) ($counts[today()->subDays($daysAgo)->toDateString()] ?? 0))->all();
    }
}
