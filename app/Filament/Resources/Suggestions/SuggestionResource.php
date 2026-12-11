<?php

namespace App\Filament\Resources\Suggestions;

use App\Enums\SuggestionCategory;
use App\Enums\SuggestionStatus;
use App\Filament\Resources\Suggestions\Pages\ListSuggestions;
use App\Filament\Resources\Suggestions\Pages\ViewSuggestion;
use App\Models\Department;
use App\Models\Suggestion;
use App\Services\SuggestionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Kotak saran karyawan (boleh tanpa nama) dan tanggapan HRD/Direksi.
 */
class SuggestionResource extends Resource
{
    protected static ?string $model = Suggestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'saran';

    protected static ?string $pluralModelLabel = 'Kotak Saran';

    protected static ?string $navigationLabel = 'Kotak Saran';

    protected static ?string $slug = 'kotak-saran';

    protected static ?int $navigationSort = 47;

    /**
     * @return Builder<Suggestion>
     */
    public static function getEloquentQuery(): Builder
    {
        return SuggestionService::scopeVisibleTo(parent::getEloquentQuery(), auth()->user())->with(['employee', 'department', 'responder']);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! SuggestionService::canHandle(auth()->user())) {
            return null;
        }

        $new = Suggestion::query()->where('status', SuggestionStatus::New)->count();

        return $new > 0 ? (string) $new : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Saran')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('category')->label('Kategori')->badge(),
                TextEntry::make('code')->label('Kode lacak')->copyable(),
                TextEntry::make('submitted_on')->label('Dikirim')->date('j F Y'),
                TextEntry::make('sender')->label('Pengirim')->state(fn (Suggestion $record): string => $record->isAnonymous() ? 'Anonim (nama tidak disimpan)' : $record->employee->name.' · '.$record->employee->nik),
                TextEntry::make('department.name')->label('Tentang departemen')->placeholder('-'),
                TextEntry::make('body')->label('Isi saran')->columnSpanFull(),
            ]),
            Section::make('Tanggapan')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('response')->label('Tanggapan')->placeholder('Belum ditanggapi')->columnSpan(2),
                TextEntry::make('responder.name')->label('Oleh')->placeholder('-')
                    ->helperText(fn (Suggestion $record): ?string => $record->responded_at?->translatedFormat('j M Y, H:i')),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Belum ada saran')
            ->emptyStateDescription('Klik "Kirim saran" untuk menyampaikan saran, ide, atau keluhan.')
            ->columns([
                TextColumn::make('title')->label('Judul')->weight('medium')->searchable()->wrap()
                    ->description(fn (Suggestion $record): string => $record->category->getLabel()),
                TextColumn::make('sender')->label('Pengirim')
                    ->state(fn (Suggestion $record): string => $record->isAnonymous() ? 'Anonim' : $record->employee->name),
                TextColumn::make('department.name')->label('Tentang')->placeholder('-'),
                TextColumn::make('submitted_on')->label('Dikirim')->date('j M Y')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(SuggestionStatus::class),
                SelectFilter::make('category')->label('Kategori')->options(SuggestionCategory::class),
            ])
            ->recordUrl(fn (Suggestion $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function submitAction(): Action
    {
        return Action::make('submit')
            ->label('Kirim saran')
            ->icon(Heroicon::OutlinedLightBulb)
            ->visible(fn (): bool => auth()->user()?->employee !== null)
            ->modalDescription('Saran yang membangun membantu perusahaan menjadi lebih baik.')
            ->schema([
                Select::make('category')->label('Kategori')->options(SuggestionCategory::class)->required()->default(SuggestionCategory::Suggestion->value),
                TextInput::make('title')->label('Judul singkat')->required()->minLength(5)->maxLength(150)->placeholder('Contoh: Tambah kipas di area packing'),
                Textarea::make('body')->label('Isi saran')->required()->minLength(10)->maxLength(3000)->rows(5),
                Select::make('department_id')->label('Tentang departemen (opsional)')->searchable()
                    ->options(fn (): array => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                Toggle::make('anonymous')->label('Kirim tanpa nama (anonim)')->default(true)
                    ->helperText('Bila aktif, nama Anda tidak disimpan sama sekali. Anda mendapat kode lacak untuk melihat tanggapan.'),
            ])
            ->action(function (array $data, SuggestionService $service): void {
                $suggestion = $service->submit(auth()->user()->employee, $data['category'], $data['title'], $data['body'], (bool) $data['anonymous'], filled($data['department_id'] ?? null) ? (int) $data['department_id'] : null);

                Notification::make()
                    ->title('Saran terkirim. Terima kasih!')
                    ->body($suggestion->isAnonymous() ? 'Simpan kode lacak ini untuk melihat tanggapan: '.$suggestion->code.' (kode tidak bisa dicari ulang).' : 'Tanggapan akan muncul di pemberitahuan dan di daftar saran Anda.')
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    public static function checkCodeAction(): Action
    {
        return Action::make('checkCode')
            ->label('Cek kode lacak')
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->color('gray')
            ->schema([TextInput::make('code')->label('Kode lacak')->placeholder('SRN-XXXXXX')->required()->maxLength(20)])
            ->action(function (array $data, SuggestionService $service): void {
                $suggestion = $service->findByCode($data['code']);

                if ($suggestion === null) {
                    Notification::make()->title('Kode tidak ditemukan')->body('Periksa lagi kode lacaknya.')->danger()->send();

                    return;
                }

                Notification::make()
                    ->title($suggestion->title.': '.$suggestion->status->getLabel())
                    ->body($suggestion->response ?? 'Belum ada tanggapan.')
                    ->info()
                    ->persistent()
                    ->send();
            });
    }

    public static function respondAction(): Action
    {
        return Action::make('respond')
            ->label('Tanggapi')
            ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
            ->visible(fn (): bool => SuggestionService::canHandle(auth()->user()))
            ->fillForm(fn (Suggestion $record): array => ['status' => $record->status === SuggestionStatus::New ? SuggestionStatus::Reviewing->value : $record->status->value, 'response' => $record->response])
            ->schema([
                Select::make('status')->label('Status')->required()
                    ->options(collect(SuggestionStatus::cases())->reject(fn (SuggestionStatus $status): bool => $status === SuggestionStatus::New)->mapWithKeys(fn (SuggestionStatus $status): array => [$status->value => $status->getLabel()])->all()),
                Textarea::make('response')->label('Tanggapan untuk karyawan')->rows(4)->maxLength(2000)
                    ->helperText('Pengirim melihat tanggapan ini (pengirim anonim lewat kode lacak).'),
            ])
            ->action(function (Suggestion $record, array $data, SuggestionService $service): void {
                $service->respond($record, auth()->user(), $data['status'], $data['response'] ?? null);
                Notification::make()->title('Tanggapan disimpan')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuggestions::route('/'),
            'view' => ViewSuggestion::route('/{record}'),
        ];
    }
}
