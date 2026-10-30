<?php

namespace App\Filament\Resources\Announcements;

use App\Filament\Resources\Announcements\Pages\ManageAnnouncements;
use App\Filament\Resources\Announcements\Pages\ViewAnnouncement;
use App\Models\Announcement;
use App\Services\AnnouncementService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $modelLabel = 'pengumuman';

    protected static ?string $pluralModelLabel = 'Pengumuman';

    protected static ?string $slug = 'pengumuman';

    protected static ?int $navigationSort = 1;

    /**
     * Karyawan hanya melihat pengumuman yang sedang tayang untuknya; HRD melihat semua termasuk draf.
     *
     * @return Builder<Announcement>
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['branch', 'department']);
        $user = auth()->user();

        return $user?->isHrd() ? $query : $query->visibleTo($user?->employee);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Judul')->required()->maxLength(150)->columnSpanFull(),
            Textarea::make('body')->label('Isi pengumuman')->required()->rows(8)->maxLength(5000)->columnSpanFull(),
            Grid::make(2)->schema([
                Select::make('branch_id')->label('Khusus cabang')->relationship('branch', 'name')->placeholder('Semua cabang'),
                Select::make('department_id')->label('Khusus departemen')->relationship('department', 'name')->placeholder('Semua departemen'),
                DatePicker::make('expires_on')->label('Tayang sampai')->helperText('Kosongkan bila tidak ada batas.')->minDate(today()),
                Toggle::make('is_pinned')->label('Sematkan di atas')->inline(false),
            ])->columnSpanFull(),
            Toggle::make('publish_now')->label('Terbitkan sekarang dan kirim notifikasi')->default(true)
                ->visibleOn('create'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(fn (Announcement $record): string => $record->title)
                ->description(fn (Announcement $record): string => ($record->published_at?->translatedFormat('l, j F Y H:i') ?? 'Belum terbit').' · '.$record->audienceLabel())
                ->schema([
                    TextEntry::make('body')->hiddenLabel()->html()->formatStateUsing(fn (string $state): string => nl2br(e($state)))
                        ->extraAttributes(['class' => 'text-base leading-relaxed']),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $isHrd = fn (): bool => (bool) auth()->user()?->isHrd();

        return $table
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('is_pinned')->orderByDesc('published_at'))
            ->emptyStateHeading('Belum ada pengumuman')
            ->emptyStateIcon('heroicon-o-megaphone')
            ->columns([
                IconColumn::make('is_pinned')->label('')->icon(fn (bool $state): string => $state ? 'heroicon-s-bookmark' : 'heroicon-o-megaphone')
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray')->tooltip(fn (bool $state): ?string => $state ? 'Disematkan' : null)->width('1%'),
                TextColumn::make('title')->label('Pengumuman')->weight('medium')->searchable()->wrap()
                    ->description(fn (Announcement $record): string => Str::limit($record->body, 110)),
                TextColumn::make('audience')->label('Untuk')->state(fn (Announcement $record): string => $record->audienceLabel())->badge()->color('gray'),
                TextColumn::make('status')->label('Status')->badge()->visible($isHrd)
                    ->state(fn (Announcement $record): string => match (true) {
                        ! $record->isPublished() => 'Draf',
                        $record->isExpired() => 'Selesai',
                        default => 'Tayang',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Tayang' => 'success',
                        'Draf' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')->label('Terbit')->since()->sortable()->placeholder('-'),
            ])
            ->recordUrl(fn (Announcement $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                self::publishAction(),
                ViewAction::make()->hidden(),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->label('Terbitkan')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription('Pengumuman langsung tampil dan notifikasi dikirim ke karyawan yang dituju.')
            ->visible(fn (Announcement $record): bool => auth()->user()?->isHrd() && $record->published_at === null)
            ->action(function (Announcement $record, AnnouncementService $service): void {
                $service->publish($record);
                Notification::make()->title('Pengumuman diterbitkan')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAnnouncements::route('/'),
            'view' => ViewAnnouncement::route('/{record}'),
        ];
    }
}
