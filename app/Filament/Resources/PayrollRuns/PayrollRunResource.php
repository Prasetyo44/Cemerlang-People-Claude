<?php

namespace App\Filament\Resources\PayrollRuns;

use App\Enums\PayFrequency;
use App\Enums\PayrollStatus;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\PayrollRuns\RelationManagers\LinesRelationManager;
use App\Filament\Resources\PayrollRuns\Schemas\PayrollRunInfolist;
use App\Models\PayrollRun;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PayrollRunResource extends Resource
{
    protected static ?string $model = PayrollRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $modelLabel = 'penggajian';

    protected static ?string $pluralModelLabel = 'Penggajian';

    protected static ?string $slug = 'penggajian';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'code';

    /**
     * HRD yang bukan Direksi/Finance hanya melihat penggajian mingguan Harian Lepas.
     *
     * @return Builder<PayrollRun>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->when($user !== null && ! $user->hasAnyRole([User::ROLE_DIRECTOR, User::ROLE_FINANCE]), fn (Builder $query) => $query->where('frequency', PayFrequency::Weekly))
            ->when($user !== null && ! $user->hasRole(User::ROLE_DIRECTOR) && $user->hasRole(User::ROLE_FINANCE) && ! $user->handlesDailyWorkerPay(), fn (Builder $query) => $query->where('status', '!=', PayrollStatus::Draft));
    }

    public static function infolist(Schema $schema): Schema
    {
        return PayrollRunInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('lines')->withSum('lines', 'net_pay'))
            ->defaultSort('period_start', 'desc')
            ->columns([
                TextColumn::make('code')->label('Nomor')->searchable(),
                TextColumn::make('period_start')->label('Periode')->state(fn (PayrollRun $record): string => $record->periodLabel())
                    ->description(fn (PayrollRun $record): string => $record->frequency->getLabel()),
                TextColumn::make('pay_date')->label('Tanggal bayar')->date('d M Y'),
                TextColumn::make('lines_count')->label('Slip'),
                TextColumn::make('lines_sum_net_pay')->label('Total transfer')->money('IDR', locale: 'id', decimalPlaces: 0),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('frequency')->label('Jenis')->options(PayFrequency::class),
                SelectFilter::make('status')->label('Status')->options(PayrollStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                DeleteAction::make()->label('Hapus draft'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayrollRuns::route('/'),
            'view' => ViewPayrollRun::route('/{record}'),
        ];
    }
}
