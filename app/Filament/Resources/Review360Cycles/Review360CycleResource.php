<?php

namespace App\Filament\Resources\Review360Cycles;

use App\Enums\Review360Relation;
use App\Enums\Review360Status;
use App\Filament\Resources\Review360Cycles\Pages\ListReview360Cycles;
use App\Filament\Resources\Review360Cycles\Pages\ViewReview360Cycle;
use App\Filament\Resources\Review360Cycles\RelationManagers\ParticipantsRelationManager;
use App\Models\Review360Cycle;
use App\Services\Review360Service;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Putaran penilaian 360 derajat yang dijalankan HRD: tambah karyawan yang dinilai, setujui penilainya, mulai, tutup, terbitkan.
 */
class Review360CycleResource extends Resource
{
    protected static ?string $model = Review360Cycle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'putaran penilaian 360';

    protected static ?string $pluralModelLabel = 'Penilaian 360';

    protected static ?string $navigationLabel = 'Penilaian 360';

    protected static ?string $slug = 'penilaian-360';

    protected static ?int $navigationSort = 41;

    /**
     * @return Builder<Review360Cycle>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount([
            'participants',
            'raters',
            'raters as submitted_count' => fn (Builder $query) => $query->whereNotNull('review360_raters.submitted_at'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('deadline')->label('Batas pengisian')->date('j F Y'),
                TextEntry::make('progress')->label('Sudah mengisi')
                    ->state(fn (Review360Cycle $record): string => $record->raters()->whereNotNull('review360_raters.submitted_at')->count().' dari '.$record->raters()->count().' penilaian')
                    ->helperText(fn (Review360Cycle $record): string => $record->participants()->count().' karyawan dinilai'),
                TextEntry::make('weights')->label('Bobot')
                    ->state(fn (Review360Cycle $record): string => collect(Review360Relation::cases())
                        ->map(fn (Review360Relation $relation): string => $relation->getLabel().' '.rtrim(rtrim(number_format((float) ($record->weights[$relation->value] ?? 0), 2, ',', ''), '0'), ',').'%')
                        ->implode(' · '))
                    ->helperText(fn (Review360Cycle $record): string => 'Kelompok selain atasan tampil bila minimal '.$record->min_raters.' penilai sudah mengisi.'),
            ]),
            Section::make('Pertanyaan (nilai 1–5)')->collapsed()->columnSpanFull()->schema([
                TextEntry::make('questions')->hiddenLabel()->listWithLineBreaks()->bulleted(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada penilaian 360')
            ->emptyStateDescription('Buat putaran, tambahkan karyawan yang dinilai, cek penilainya, lalu mulai. Penilai mengisi dari website atau HP.')
            ->columns([
                TextColumn::make('name')->label('Putaran')->weight('medium')->searchable()
                    ->description(fn (Review360Cycle $record): string => 'Batas '.$record->deadline->translatedFormat('j M Y')),
                TextColumn::make('participants_count')->label('Dinilai')->suffix(' orang'),
                TextColumn::make('submitted_count')->label('Sudah mengisi')
                    ->formatStateUsing(fn (Review360Cycle $record): string => $record->submitted_count.' / '.$record->raters_count),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->recordUrl(fn (Review360Cycle $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function createAction(): Action
    {
        return Action::make('create')
            ->label('Buat putaran')
            ->icon(Heroicon::OutlinedUserGroup)
            ->visible(fn (): bool => Review360Service::canManage(auth()->user()))
            ->modalHeading('Putaran penilaian 360 baru')
            ->modalDescription('Bobot, minimal penilai, dan pertanyaan diambil dari Aturan Penilaian 360 saat ini.')
            ->schema([
                TextInput::make('name')->label('Nama putaran')->placeholder('Penilaian 360 Semester 2 2026')->required()->maxLength(120),
                DatePicker::make('deadline')->label('Batas pengisian')->required()->native(false)->minDate(today())->default(today()->addDays(14)),
            ])
            ->action(function (array $data, Review360Service $service, Action $action): void {
                $cycle = $service->createCycle($data['name'], $data['deadline'], auth()->user());
                Notification::make()->title('Putaran dibuat. Tambahkan karyawan yang dinilai.')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $cycle]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $service = fn (): Review360Service => app(Review360Service::class);
        $manages = fn (): bool => Review360Service::canManage(auth()->user());

        return [
            Action::make('open')->label(fn (Review360Cycle $record): string => $record->status === Review360Status::Closed ? 'Buka lagi' : 'Mulai penilaian')
                ->icon(Heroicon::OutlinedPlay)->color('primary')
                ->visible(fn (Review360Cycle $record): bool => $manages() && in_array($record->status, [Review360Status::Draft, Review360Status::Closed], true))
                ->requiresConfirmation()
                ->modalDescription('Semua penilai mendapat pemberitahuan di website dan HP. Penilai tetap bisa ditambah selama penilaian berjalan.')
                ->action(function (Review360Cycle $record) use ($service): void {
                    $service()->open($record, auth()->user());
                    Notification::make()->title('Penilaian 360 dimulai')->success()->send();
                }),
            Action::make('close')->label('Tutup pengisian')->icon(Heroicon::OutlinedLockClosed)->color('warning')
                ->visible(fn (Review360Cycle $record): bool => $manages() && $record->status === Review360Status::Open)
                ->requiresConfirmation()
                ->modalDescription('Penilai tidak bisa mengisi lagi dan nilai akhir dihitung. Hasil belum terlihat karyawan sampai diterbitkan.')
                ->action(function (Review360Cycle $record) use ($service): void {
                    $service()->close($record, auth()->user());
                    Notification::make()->title('Pengisian ditutup, silakan cek hasilnya')->success()->send();
                }),
            Action::make('publish')->label('Terbitkan hasil')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
                ->visible(fn (Review360Cycle $record): bool => $manages() && $record->status === Review360Status::Closed)
                ->requiresConfirmation()
                ->modalDescription('Setiap karyawan bisa melihat hasilnya (hanya rata-rata kelompok, tanpa nama penilai) dan menerima notifikasi.')
                ->action(function (Review360Cycle $record) use ($service): void {
                    $service()->publish($record, auth()->user());
                    Notification::make()->title('Hasil penilaian 360 diterbitkan')->success()->send();
                }),
            DeleteAction::make()->label('Hapus'),
        ];
    }

    public static function getRelations(): array
    {
        return [
            ParticipantsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReview360Cycles::route('/'),
            'view' => ViewReview360Cycle::route('/{record}'),
        ];
    }
}
