<?php

namespace App\Filament\Resources\CollectiveLeaves;

use App\Filament\Resources\CollectiveLeaves\Pages\ManageCollectiveLeaves;
use App\Filament\Resources\CollectiveLeaves\Pages\ViewCollectiveLeave;
use App\Filament\Resources\CollectiveLeaves\RelationManagers\RequestsRelationManager;
use App\Models\CollectiveLeave;
use App\Services\CollectiveLeaveService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CollectiveLeaveResource extends Resource
{
    protected static ?string $model = CollectiveLeave::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $modelLabel = 'cuti bersama';

    protected static ?string $pluralModelLabel = 'Cuti Bersama';

    protected static ?string $slug = 'cuti-bersama';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->placeholder('Contoh: Idul Fitri 2027')->required()->maxLength(100)->columnSpanFull(),
            Repeater::make('dates')->label('Tanggal cuti bersama')
                ->simple(DatePicker::make('date')->required()->minDate(today()->addDay())->distinct())
                ->defaultItems(1)
                ->minItems(1)
                ->maxItems(CollectiveLeaveService::MAX_DATES)
                ->addActionLabel('Tambah tanggal')
                ->addActionAlignment(Alignment::Start)
                ->deletable(fn (Get $get): bool => count((array) $get('dates')) > 1)
                ->reorderable(false)
                ->live(onBlur: true)
                ->helperText(fn (Get $get): string => self::previewText(collect((array) $get('dates'))
                    ->map(fn ($item): ?string => is_array($item) ? ($item['date'] ?? null) : $item)
                    ->filter()->values()->all()))
                ->columnSpanFull(),
            Toggle::make('announce')->label('Umumkan ke semua karyawan')->default(true)->columnSpanFull(),
        ]);
    }

    /**
     * Ringkasan untuk HRD sebelum menyimpan: berapa orang terpotong dan siapa yang saldonya kurang.
     *
     * @param  list<string>  $dates
     */
    public static function previewText(array $dates): string
    {
        $rows = app(CollectiveLeaveService::class)->preview($dates);

        if ($rows->isEmpty()) {
            return 'Saldo cuti tahunan karyawan tetap dan kontrak akan langsung dipotong sesuai hari kerjanya. Harian lepas tidak ikut.';
        }

        $text = sprintf('%d karyawan, total %d hari cuti dipotong.', $rows->count(), $rows->sum(fn (array $row): int => count($row['dates'])));
        $short = $rows->filter(fn (array $row): bool => $row['after'] < 0);

        if ($short->isNotEmpty()) {
            $text .= ' Saldo kurang: '.$short->take(5)->map(fn (array $row): string => $row['employee']->name.' (sisa '.CollectiveLeaveService::days($row['available']).')')->implode(', ')
                .($short->count() > 5 ? ', …' : '').'. Tambah saldonya di menu Saldo Cuti dulu.';
        }

        return $text;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextEntry::make('dates')->label('Tanggal')->state(fn (CollectiveLeave $record): string => $record->datesLabel()),
                TextEntry::make('status')->label('Status')->badge()
                    ->state(fn (CollectiveLeave $record): string => self::status($record))
                    ->color(fn (string $state): string => self::statusColor($state)),
                TextEntry::make('author.name')->label('Dibuat oleh')
                    ->helperText(fn (CollectiveLeave $record): string => $record->created_at->translatedFormat('j M Y H:i')),
                TextEntry::make('cancel_reason')->label('Alasan batal')->visible(fn (CollectiveLeave $record): bool => $record->isCancelled())->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada cuti bersama')
            ->emptyStateDescription('Buat rencana cuti bersama, saldo cuti karyawan langsung terpotong otomatis.')
            ->emptyStateIcon(Heroicon::OutlinedCalendarDateRange)
            ->modifyQueryUsing(fn ($query) => $query->withCount(['requests as charged_days' => fn ($query) => $query->where('status', 'disetujui')]))
            ->columns([
                TextColumn::make('name')->label('Nama')->weight('medium')->searchable()
                    ->description(fn (CollectiveLeave $record): string => $record->datesLabel()),
                TextColumn::make('dates')->label('Lama')
                    ->state(fn (CollectiveLeave $record): string => count((array) $record->dates).' hari'),
                TextColumn::make('charged_days')->label('Karyawan terpotong')
                    ->formatStateUsing(fn (int $state): string => $state.' orang'),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (CollectiveLeave $record): string => self::status($record))
                    ->color(fn (string $state): string => self::statusColor($state)),
                TextColumn::make('created_at')->label('Dibuat')->since(),
            ])
            ->recordUrl(fn (CollectiveLeave $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([self::cancelAction()]);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Batalkan')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (CollectiveLeave $record): bool => auth()->user()?->isHrd() && $record->isCancellable())
            ->modalHeading('Batalkan cuti bersama')
            ->modalDescription('Cuti setiap karyawan dibatalkan dan saldo cutinya dikembalikan.')
            ->schema([Textarea::make('reason')->label('Alasan')->required()->maxLength(255)])
            ->action(function (CollectiveLeave $record, array $data, CollectiveLeaveService $service): void {
                $service->cancel($record, auth()->user(), $data['reason']);
                Notification::make()->title('Cuti bersama dibatalkan, saldo cuti dikembalikan')->success()->send();
            });
    }

    public static function status(CollectiveLeave $record): string
    {
        return match (true) {
            $record->isCancelled() => 'Dibatalkan',
            $record->firstDate()->isAfter(today()) => 'Akan datang',
            default => 'Berjalan / selesai',
        };
    }

    private static function statusColor(string $status): string
    {
        return match ($status) {
            'Akan datang' => 'info',
            'Dibatalkan' => 'gray',
            default => 'success',
        };
    }

    public static function getRelations(): array
    {
        return [
            RequestsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCollectiveLeaves::route('/'),
            'view' => ViewCollectiveLeave::route('/{record}'),
        ];
    }
}
