<?php

namespace App\Filament\Resources\PayrollRuns\Schemas;

use App\Models\PayrollRun;
use Closure;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PayrollRunInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $total = fn (string $column): Closure => fn (PayrollRun $record): int => (int) $record->lines()->sum($column);

        return $schema
            ->columns(4)
            ->components([
                Section::make('Penggajian')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('code')->label('Nomor'),
                        TextEntry::make('period_start')->label('Periode')->state(fn (PayrollRun $record): string => $record->periodLabel()),
                        TextEntry::make('pay_date')->label('Tanggal bayar')->date('d M Y'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('gross')->label('Total pendapatan')->state($total('gross_pay'))->money('IDR', locale: 'id', decimalPlaces: 0),
                        TextEntry::make('pph21')->label('Total PPh 21')->state($total('pph21'))->money('IDR', locale: 'id', decimalPlaces: 0),
                        TextEntry::make('net')->label('Total transfer')->state($total('net_pay'))->money('IDR', locale: 'id', decimalPlaces: 0)->weight('bold'),
                        TextEntry::make('without_account')->label('Slip tanpa rekening')
                            ->state(fn (PayrollRun $record): int => $record->lines()->whereNull('bank_account_number')->where('net_pay', '>', 0)->count())
                            ->color(fn (int $state): string => $state > 0 ? 'danger' : 'success'),
                        TextEntry::make('holiday_name')->label('THR')
                            ->state(fn (PayrollRun $record): ?string => $record->holiday_date === null ? null
                                : "{$record->holiday_name} {$record->holiday_date->translatedFormat('j F Y')} · total Rp".number_format((int) $record->lines()->sum('holiday_bonus'), 0, ',', '.'))
                            ->placeholder('Tidak ada THR di periode ini'),
                        TextEntry::make('confirmed_at')->label('Dikonfirmasi')
                            ->formatStateUsing(fn (PayrollRun $record): string => $record->confirmed_at->translatedFormat('d M Y H:i').' oleh '.$record->confirmedBy?->name)
                            ->placeholder('-'),
                        TextEntry::make('paid_at')->label('Dibayar')
                            ->formatStateUsing(fn (PayrollRun $record): string => $record->paid_at->translatedFormat('d M Y').' · '.$record->payment_reference.' · oleh '.$record->paidBy?->name)
                            ->placeholder('-'),
                    ]),
            ]);
    }
}
