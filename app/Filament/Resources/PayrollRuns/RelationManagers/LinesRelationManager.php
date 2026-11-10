<?php

namespace App\Filament\Resources\PayrollRuns\RelationManagers;

use App\Filament\Actions\PayrollActions;
use App\Models\PayrollLine;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Slip gaji';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $money = fn (string $name, string $label): TextColumn => TextColumn::make($name)->label($label)->numeric(locale: 'id')
            ->summarize(Sum::make()->label('')->numeric(locale: 'id'));

        return $table
            ->recordTitleAttribute('employee_name')
            ->defaultSort('employee_name')
            ->paginated([25, 50, 100, 'all'])
            ->columns([
                TextColumn::make('employee_name')->label('Karyawan')->searchable(['employee_name', 'employee_nik'])->wrap()
                    ->description(fn (PayrollLine $record): string => $record->employee_nik.' · '.$record->department_name),
                TextColumn::make('days_worked')->label('Hari'),
                $money('base_pay', 'Gaji/upah'),
                TextColumn::make('allowances')->label('Tunjangan')->numeric(locale: 'id')
                    ->state(fn (PayrollLine $record): int => $record->fixed_allowance + $record->extra_allowance),
                TextColumn::make('overtime_pay')->label('Lembur')->numeric(locale: 'id')
                    ->description(fn (PayrollLine $record): string => $record->overtime_hours > 0 ? rtrim(rtrim(number_format($record->overtime_hours, 2, ',', '.'), '0'), ',').' jam' : ''),
                $money('meal_allowance', 'Uang makan'),
                $money('holiday_bonus', 'THR')
                    ->visible(fn (): bool => $this->getOwnerRecord()->holiday_date !== null),
                TextColumn::make('adjustments')->label('Koreksi lalu')->numeric(locale: 'id')
                    ->state(fn (PayrollLine $record): int => $record->adjustment_addition - $record->adjustment_deduction)
                    ->color(fn (int $state): ?string => $state < 0 ? 'danger' : ($state > 0 ? 'success' : null))
                    ->toggleable(),
                TextColumn::make('bpjs')->label('BPJS')->numeric(locale: 'id')
                    ->state(fn (PayrollLine $record): int => $record->employeeBpjsTotal()),
                $money('pph21', 'PPh 21'),
                TextColumn::make('other_deductions')->label('Potongan + koperasi')->numeric(locale: 'id')
                    ->state(fn (PayrollLine $record): int => $record->deduction + $record->cooperative_deduction),
                $money('loan_deduction', 'Kasbon')->toggleable(),
                $money('net_pay', 'Gaji bersih')->weight('bold'),
                TextColumn::make('bank_account_number')->label('Rekening')->placeholder('Belum ada')->color(fn ($state): ?string => $state ? null : 'danger'),
                TextColumn::make('calculation_note')->label('Catatan')->placeholder('-')->color('warning')->wrap()->toggleable(),
            ])
            ->recordActions([
                PayrollActions::editLine(),
                PayrollActions::adjustLine(),
                Action::make('print')->label('Slip')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (PayrollLine $record): string => route('payslips.print', $record), shouldOpenInNewTab: true),
            ]);
    }
}
