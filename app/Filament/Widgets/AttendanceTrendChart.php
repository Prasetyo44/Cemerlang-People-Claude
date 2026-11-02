<?php

namespace App\Filament\Widgets;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use Filament\Widgets\ChartWidget;

/**
 * Grafik kehadiran 14 hari terakhir (tepat waktu vs terlambat) untuk tim pengguna, atau seluruh karyawan bagi HRD.
 */
class AttendanceTrendChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Kehadiran 14 hari terakhir';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return TodayAttendanceStats::canView();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $employeeIds = TodayAttendanceStats::scopeEmployeeIds(auth()->user());
        $days = collect(range(13, 0))->map(fn (int $daysAgo) => today()->subDays($daysAgo));

        $rows = Attendance::query()
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->whereBetween('work_date', [$days->first(), $days->last()])
            ->selectRaw('date(work_date) as day, status, count(*) as total')
            ->groupBy('day', 'status')
            ->get()
            ->groupBy('day');

        $series = fn (AttendanceStatus ...$statuses): array => $days
            ->map(fn ($day): int => (int) ($rows->get($day->toDateString())?->whereIn('status', $statuses)->sum('total') ?? 0))
            ->all();

        return [
            'datasets' => [
                [
                    'label' => 'Tepat waktu',
                    'data' => $series(AttendanceStatus::Present, AttendanceStatus::FieldDuty),
                    'backgroundColor' => '#24221f',
                    'borderRadius' => 999,
                    'stack' => 'hadir',
                ],
                [
                    'label' => 'Terlambat',
                    'data' => $series(AttendanceStatus::Late),
                    'backgroundColor' => '#f2c230',
                    'borderRadius' => 999,
                    'stack' => 'hadir',
                ],
            ],
            'labels' => $days->map(fn ($day): string => $day->translatedFormat('D j'))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => [
                'x' => ['stacked' => true, 'grid' => ['display' => false]],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
        ];
    }
}
