<?php

namespace App\Filament\Resources\PeriodLocks;

use App\Filament\Resources\PeriodLocks\Pages\ManagePeriodLocks;
use App\Models\PeriodLock;
use App\Models\PeriodLockEvent;
use App\Services\PeriodLockService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Tutup periode absensi per bulan oleh HRD sebelum/ sesudah penggajian, supaya data gaji tidak bergeser.
 */
class PeriodLockResource extends Resource
{
    protected static ?string $model = PeriodLock::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $modelLabel = 'periode';

    protected static ?string $pluralModelLabel = 'Tutup Periode';

    protected static ?string $slug = 'tutup-periode';

    protected static ?int $navigationSort = 15;

    public static function table(Table $table): Table
    {
        $service = fn (): PeriodLockService => app(PeriodLockService::class);

        return $table
            ->defaultSort('month', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('month')->label('Bulan')->formatStateUsing(fn (PeriodLock $record): string => $record->label())->weight('medium'),
                TextColumn::make('is_closed')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Ditutup' : 'Terbuka')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray')
                    ->icon(fn (bool $state): Heroicon => $state ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedLockOpen),
                TextColumn::make('readiness')->label('Kesiapan')->wrap()
                    ->state(function (PeriodLock $record) use ($service): string {
                        if ($record->is_closed) {
                            return 'Absensi dan pengajuan terkunci';
                        }

                        $blockers = $service()->blockers($record->month);

                        return $blockers === [] ? 'Siap ditutup' : implode(' ', $blockers);
                    })
                    ->color(fn (string $state): ?string => $state === 'Siap ditutup' ? 'success' : ($state === 'Absensi dan pengajuan terkunci' ? null : 'warning')),
                TextColumn::make('changedBy.name')->label('Terakhir diubah')->placeholder('-')
                    ->description(fn (PeriodLock $record): ?string => $record->changed_at?->translatedFormat('j M Y H:i')),
                TextColumn::make('reason')->label('Catatan')->placeholder('-')->limit(50)->wrap(),
            ])
            ->recordActions([
                Action::make('close')->label('Tutup periode')->icon(Heroicon::OutlinedLockClosed)->color('primary')
                    ->visible(fn (PeriodLock $record): bool => ! $record->is_closed && $record->month->endOfMonth()->isPast())
                    ->modalHeading(fn (PeriodLock $record): string => "Tutup periode {$record->label()}")
                    ->modalDescription('Setelah ditutup, absensi, koreksi, cuti/izin, dan pembatalan pengajuan di bulan ini tidak bisa diubah lagi. Scan mesin yang datang terlambat tidak mengubah absensi.')
                    ->schema([
                        Textarea::make('reason')->label('Catatan')->required()->minLength(5)->maxLength(500)->default('Rekap absensi sudah dicek, siap untuk gaji.'),
                    ])
                    ->action(function (PeriodLock $record, array $data) use ($service): void {
                        $service()->close($record->month, $data['reason'], auth()->user());
                        Notification::make()->title("Periode {$record->label()} ditutup")->success()->send();
                    }),
                Action::make('reopen')->label('Buka kembali')->icon(Heroicon::OutlinedLockOpen)->color('gray')
                    ->visible(fn (PeriodLock $record): bool => $record->is_closed)
                    ->modalHeading(fn (PeriodLock $record): string => "Buka kembali {$record->label()}")
                    ->modalDescription(function (PeriodLock $record) use ($service): string {
                        $codes = $service()->confirmedPayrollCodes($record->month);

                        return $codes === []
                            ? 'Absensi dan pengajuan bulan ini bisa diubah lagi. Tutup kembali setelah selesai.'
                            : 'Gaji bulan ini sudah dikonfirmasi ('.implode(', ', $codes).'). Perubahan absensi tidak mengubah slip itu; bila ada selisih, minta Direksi membuat gaji susulan/koreksi di slip berikutnya.';
                    })
                    ->schema([
                        Textarea::make('reason')->label('Alasan membuka')->required()->minLength(10)->maxLength(500)
                            ->placeholder('Contoh: koreksi absen Joko 14 Okt, berita acara BA/HRD/2026/031'),
                    ])
                    ->action(function (PeriodLock $record, array $data) use ($service): void {
                        $service()->reopen($record->month, $data['reason'], auth()->user());
                        Notification::make()->title("Periode {$record->label()} dibuka kembali")->warning()->send();
                    }),
                Action::make('history')->label('Riwayat')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->visible(fn (PeriodLock $record): bool => $record->events()->exists())
                    ->modalHeading(fn (PeriodLock $record): string => "Riwayat {$record->label()}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->schema([
                        RepeatableEntry::make('events')->hiddenLabel()->contained(false)->schema([
                            TextEntry::make('action')->hiddenLabel()->weight('medium')
                                ->helperText(fn (PeriodLockEvent $record): string => $record->actor_name.' · '.$record->created_at->translatedFormat('j M Y H:i')),
                            TextEntry::make('note')->hiddenLabel()->placeholder('-'),
                        ]),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePeriodLocks::route('/'),
        ];
    }
}
