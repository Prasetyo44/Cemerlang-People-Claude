<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\EmployeeRequests\EmployeeRequestResource;
use App\Models\EmployeeRequest;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lima pengajuan terakhir milik pengguna beserta statusnya.
 */
class MyRecentRequestsWidget extends TableWidget
{
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        return auth()->user()?->employee !== null;
    }

    /**
     * Karyawan tanpa tim tidak melihat widget tim, jadi daftar ini dibuat selebar halaman.
     *
     * @return int|string|array<string, int|string|null>
     */
    public function getColumnSpan(): int|string|array
    {
        return TodayAttendanceStats::canView() ? 1 : 'full';
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pengajuan saya terakhir')
            ->query(fn (): Builder => EmployeeRequest::query()->with('leaveType')->where('employee_id', auth()->user()->employee->id))
            ->defaultSort('created_at', 'desc')
            ->paginated(false)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->limit(5))
            ->recordUrl(fn (EmployeeRequest $record): string => EmployeeRequestResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Gunakan tombol "Ajukan cuti / izin" di atas.')
            ->emptyStateIcon('heroicon-o-document-text')
            ->columns([
                TextColumn::make('kind')->label('Jenis')->weight('medium')
                    ->formatStateUsing(fn (EmployeeRequest $record): string => $record->leaveType?->name ?? $record->kind->getLabel())
                    ->description(fn (EmployeeRequest $record): string => $record->code),
                TextColumn::make('start_date')->label('Tanggal')->date('j M Y'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->headerActions([
                Action::make('all')->label('Lihat semua')->link()->url(EmployeeRequestResource::getUrl('index')),
            ]);
    }
}
