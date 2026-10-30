<?php

namespace App\Filament\Pages;

use App\Enums\PayrollStatus;
use App\Models\PayrollLine;
use App\Models\User;
use App\Services\MenuAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Slip gaji milik karyawan yang sedang login, hanya yang sudah dikonfirmasi Direksi.
 */
class MyPayslips extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $slug = 'slip-gaji';

    protected static ?string $navigationLabel = 'Slip Gaji Saya';

    protected static ?string $title = 'Slip Gaji Saya';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->employee !== null && MenuAccess::allows($user, 'payslips');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => PayrollLine::query()
                ->where('employee_id', auth()->user()->employee->id)
                ->whereHas('payrollRun', fn (Builder $query) => $query->whereIn('status', [PayrollStatus::Final, PayrollStatus::Paid]))
                ->with('payrollRun'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada slip gaji')
            ->columns([
                TextColumn::make('payrollRun.period_start')->label('Periode')
                    ->state(fn (PayrollLine $record): string => $record->payrollRun->periodLabel()),
                TextColumn::make('payrollRun.pay_date')->label('Tanggal bayar')->date('d M Y'),
                TextColumn::make('gross_pay')->label('Pendapatan')->money('IDR', locale: 'id', decimalPlaces: 0),
                TextColumn::make('net_pay')->label('Diterima')->money('IDR', locale: 'id', decimalPlaces: 0)->weight('bold'),
                TextColumn::make('payrollRun.status')->label('Status')->badge(),
            ])
            ->recordActions([
                Action::make('print')->label('Lihat slip')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (PayrollLine $record): string => route('payslips.print', $record), shouldOpenInNewTab: true),
            ]);
    }
}
