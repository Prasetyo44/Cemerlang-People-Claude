<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Untuk HRD: kontrak kerja dan masa percobaan yang berakhir dalam 60 hari, supaya keputusan perpanjangan tidak terlambat.
 */
class ExpiringContractsWidget extends TableWidget
{
    protected static ?int $sort = 4;

    public const DAYS_AHEAD = 60;

    public static function canView(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->isHrd() ?? false;
    }

    public function table(Table $table): Table
    {
        $limit = today()->addDays(self::DAYS_AHEAD);

        return $table
            ->heading('Kontrak & masa percobaan segera berakhir')
            ->query(fn (): Builder => Employee::query()
                ->with(['department', 'position'])
                ->where('is_active', true)
                ->where(fn (Builder $query) => $query
                    ->whereBetween('contract_end_date', [today()->subDays(30), $limit])
                    ->orWhereBetween('probation_end_date', [today(), $limit])))
            ->defaultSort('contract_end_date')
            ->paginated([5])
            ->recordUrl(fn (Employee $record): string => EmployeeResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Tidak ada yang segera berakhir')
            ->emptyStateDescription('Kontrak dan masa percobaan dalam '.self::DAYS_AHEAD.' hari ke depan akan muncul di sini.')
            ->emptyStateIcon('heroicon-o-document-check')
            ->columns([
                TextColumn::make('name')->label('Karyawan')->weight('medium')
                    ->description(fn (Employee $record): string => trim(($record->position?->name ?? '').' · '.($record->department?->name ?? ''), ' ·')),
                TextColumn::make('ends')->label('Berakhir')
                    ->state(fn (Employee $record): string => $this->ending($record)['label'])
                    ->description(fn (Employee $record): string => $this->ending($record)['date']->translatedFormat('j M Y'))
                    ->badge()
                    ->color(fn (Employee $record): string => $this->ending($record)['days'] <= 7 ? 'danger' : 'warning'),
                TextColumn::make('remaining')->label('Sisa')
                    ->state(fn (Employee $record): string => ($days = $this->ending($record)['days']) < 0 ? 'Lewat '.abs($days).' hari' : $days.' hari'),
            ]);
    }

    /**
     * Yang lebih dulu berakhir di antara kontrak dan masa percobaan.
     *
     * @return array{label: string, date: CarbonImmutable, days: int}
     */
    private function ending(Employee $employee): array
    {
        $contract = $employee->contract_end_date;
        $probation = $employee->probation_end_date !== null && $employee->probation_end_date->greaterThanOrEqualTo(today()) ? $employee->probation_end_date : null;
        $useProbation = $probation !== null && ($contract === null || $probation->isBefore($contract));
        $date = $useProbation ? $probation : $contract;

        return [
            'label' => $useProbation ? 'Masa percobaan' : 'Kontrak',
            'date' => $date,
            'days' => (int) today()->diffInDays($date, false),
        ];
    }
}
