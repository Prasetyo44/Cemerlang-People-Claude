<?php

namespace App\Filament\Widgets;

use App\Enums\RequestKind;
use App\Enums\RequestStatus;
use App\Models\EmployeeRequest;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Siapa saja (di tim pengguna, atau semua untuk HRD) yang cuti/izin/sakit/dinas luar dalam 7 hari ke depan.
 */
class AwayThisWeekWidget extends TableWidget
{
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return TodayAttendanceStats::canView();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Tidak di kantor 7 hari ke depan')
            ->query(function (): Builder {
                $employeeIds = TodayAttendanceStats::scopeEmployeeIds(auth()->user());

                return EmployeeRequest::query()
                    ->with(['employee.department', 'leaveType'])
                    ->whereIn('kind', [RequestKind::Leave, RequestKind::Permission, RequestKind::Sick, RequestKind::FieldDuty])
                    ->whereIn('status', [RequestStatus::Approved, RequestStatus::Pending])
                    ->whereDate('end_date', '>=', today())
                    ->whereDate('start_date', '<=', today()->addDays(6))
                    ->when($employeeIds !== null, fn (Builder $query) => $query->whereIn('employee_id', $employeeIds));
            })
            ->defaultSort('start_date')
            ->paginated([5])
            ->emptyStateHeading('Semua masuk kerja')
            ->emptyStateDescription('Tidak ada cuti, izin, atau sakit dalam 7 hari ke depan.')
            ->emptyStateIcon('heroicon-o-face-smile')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')
                    ->description(fn (EmployeeRequest $record): string => $record->employee->department?->name ?? ''),
                TextColumn::make('leaveType.name')->label('Keterangan')
                    ->default(fn (EmployeeRequest $record): string => $record->kind->getLabel())
                    ->description(fn (EmployeeRequest $record): string => $record->start_date->equalTo($record->end_date)
                        ? $record->start_date->translatedFormat('l, j M')
                        : $record->start_date->translatedFormat('j M').' – '.$record->end_date->translatedFormat('j M')),
                TextColumn::make('status')->label('Status')->badge(),
            ]);
    }
}
