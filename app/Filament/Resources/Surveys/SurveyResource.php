<?php

namespace App\Filament\Resources\Surveys;

use App\Enums\SurveyStatus;
use App\Filament\Resources\Surveys\Pages\ListSurveys;
use App\Filament\Resources\Surveys\Pages\ViewSurvey;
use App\Models\Department;
use App\Models\Survey;
use App\Services\SurveyService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Survei anonim: HRD menyusun dan membuka, karyawan mengisi sekali, HRD/Direksi melihat rekap.
 */
class SurveyResource extends Resource
{
    protected static ?string $model = Survey::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'survei';

    protected static ?string $pluralModelLabel = 'Survei Anonim';

    protected static ?string $navigationLabel = 'Survei Anonim';

    protected static ?string $slug = 'survei';

    protected static ?int $navigationSort = 48;

    /**
     * @return Builder<Survey>
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->withCount('responses');

        if (SurveyService::canSeeResults($user)) {
            return $query;
        }

        $service = app(SurveyService::class);
        $ids = Survey::query()->where('status', SurveyStatus::Open)->get()
            ->filter(fn (Survey $survey): bool => $service->isTarget($survey, $user?->employee))->pluck('id');

        return $query->whereIn('id', $ids);
    }

    public static function getNavigationBadge(): ?string
    {
        $employee = auth()->user()?->employee;

        if ($employee === null) {
            return null;
        }

        $open = app(SurveyService::class)->openFor($employee)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Survei')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('closes_on')->label('Ditutup')->date('j F Y')->placeholder('Ditutup manual oleh HRD'),
                TextEntry::make('targets')->label('Untuk')->state(fn (Survey $record): string => (array) $record->department_ids === [] ? 'Semua karyawan' : Department::query()->whereIn('id', (array) $record->department_ids)->pluck('name')->implode(', ')),
                TextEntry::make('mine')->label('Anda')->state(fn (Survey $record): string => auth()->user()?->employee !== null && app(SurveyService::class)->hasAnswered($record, auth()->user()->employee) ? 'Sudah mengisi' : 'Belum mengisi'),
                TextEntry::make('description')->label('Keterangan')->placeholder('-')->columnSpanFull(),
            ]),
            Section::make('Rekap jawaban')->columnSpanFull()
                ->visible(fn (): bool => SurveyService::canSeeResults(auth()->user()))
                ->schema([
                    ViewEntry::make('results')->hiddenLabel()->view('filament.surveys.results')
                        ->state(fn (Survey $record): array => app(SurveyService::class)->results($record)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $service = app(SurveyService::class);

        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Belum ada survei')
            ->emptyStateDescription('Survei yang dibuka HRD untuk Anda akan muncul di sini.')
            ->columns([
                TextColumn::make('title')->label('Judul')->weight('medium')->searchable()->wrap()
                    ->description(fn (Survey $record): string => count((array) $record->questions).' pertanyaan'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('closes_on')->label('Ditutup')->date('j M Y')->placeholder('-'),
                TextColumn::make('responses_count')->label('Pengisi')->visible(fn (): bool => SurveyService::canSeeResults(auth()->user())),
                TextColumn::make('mine')->label('Anda')
                    ->state(fn (Survey $record): string => auth()->user()?->employee !== null && $service->hasAnswered($record, auth()->user()->employee) ? 'Sudah mengisi' : 'Belum mengisi')
                    ->badge()->color(fn (string $state): string => $state === 'Sudah mengisi' ? 'success' : 'warning'),
            ])
            ->recordUrl(fn (Survey $record): string => self::getUrl('view', ['record' => $record]));
    }

    /**
     * @return array<int, mixed>
     */
    public static function formSchema(): array
    {
        return [
            TextInput::make('title')->label('Judul')->required()->minLength(5)->maxLength(150)->placeholder('Contoh: Survei kepuasan kerja 2026'),
            Textarea::make('description')->label('Keterangan untuk karyawan')->rows(2)->maxLength(1000),
            Select::make('department_ids')->label('Untuk departemen')->multiple()->placeholder('Semua karyawan')
                ->options(fn (): array => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('Kosongkan untuk semua karyawan. Sub-departemen ikut otomatis.'),
            DatePicker::make('closes_on')->label('Tutup otomatis setelah tanggal')->native(false),
            Repeater::make('questions')->label('Pertanyaan')->required()->minItems(1)->maxItems(30)->columns(3)
                ->itemLabel(fn (array $state): ?string => $state['text'] ?? null)
                ->schema([
                    TextInput::make('text')->label('Pertanyaan')->required()->maxLength(255)->columnSpan(2),
                    Select::make('type')->label('Jenis jawaban')->required()->live()->default(Survey::TYPE_SCALE)->selectablePlaceholder(false)
                        ->options([Survey::TYPE_SCALE => 'Nilai 1-5', Survey::TYPE_CHOICE => 'Pilihan', Survey::TYPE_TEXT => 'Isian bebas']),
                    Textarea::make('options')->label('Pilihan jawaban (satu per baris)')->rows(3)->columnSpanFull()
                        ->visible(fn (Get $get): bool => $get('type') === Survey::TYPE_CHOICE)->required(fn (Get $get): bool => $get('type') === Survey::TYPE_CHOICE),
                ]),
        ];
    }

    public static function createAction(): Action
    {
        return Action::make('create')
            ->label('Buat survei')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => SurveyService::canManage(auth()->user()))
            ->modalWidth('4xl')
            ->schema(self::formSchema())
            ->action(function (array $data, SurveyService $service, Action $action): void {
                $survey = $service->save(null, $data, auth()->user());
                Notification::make()->title('Survei disimpan sebagai draft. Klik "Buka survei" bila sudah siap.')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $survey]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $manages = fn (): bool => SurveyService::canManage(auth()->user());

        return [
            Action::make('answer')->label('Isi survei')->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn (Survey $record): bool => ($employee = auth()->user()?->employee) !== null && $record->status === SurveyStatus::Open
                    && app(SurveyService::class)->isTarget($record, $employee) && ! app(SurveyService::class)->hasAnswered($record, $employee))
                ->modalDescription('Jawaban Anda anonim: nama tidak disimpan bersama jawaban.')
                ->modalWidth('2xl')
                ->schema(fn (Survey $record): array => collect((array) $record->questions)->map(fn (array $question, int $index) => match ($question['type']) {
                    Survey::TYPE_SCALE => ToggleButtons::make('answers.'.$index)->label(($index + 1).'. '.$question['text'])->inline()->required()
                        ->options([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'])->helperText('1 = sangat tidak setuju / sangat buruk, 5 = sangat setuju / sangat baik'),
                    Survey::TYPE_CHOICE => Radio::make('answers.'.$index)->label(($index + 1).'. '.$question['text'])->required()
                        ->options(array_combine($question['options'], $question['options'])),
                    default => Textarea::make('answers.'.$index)->label(($index + 1).'. '.$question['text'])->rows(2)->maxLength(1000),
                })->all())
                ->action(function (Survey $record, array $data, SurveyService $service): void {
                    $answers = (array) ($data['answers'] ?? []);
                    $service->answer($record, auth()->user()->employee, array_map(fn (int $index): mixed => $answers[$index] ?? null, array_keys((array) $record->questions)));
                    Notification::make()->title('Terima kasih, jawaban Anda tersimpan tanpa nama.')->success()->send();
                }),
            Action::make('edit')->label('Ubah')->icon(Heroicon::OutlinedPencil)->color('gray')
                ->visible(fn (Survey $record): bool => $manages() && $record->status === SurveyStatus::Draft)
                ->modalWidth('4xl')
                ->fillForm(fn (Survey $record): array => [
                    'title' => $record->title, 'description' => $record->description, 'department_ids' => (array) $record->department_ids,
                    'closes_on' => $record->closes_on?->toDateString(),
                    'questions' => collect((array) $record->questions)->map(fn (array $question): array => [...$question, 'options' => implode("\n", $question['options'] ?? [])])->all(),
                ])
                ->schema(self::formSchema())
                ->action(function (Survey $record, array $data, SurveyService $service): void {
                    $service->save($record, $data, auth()->user());
                    Notification::make()->title('Survei diperbarui')->success()->send();
                }),
            Action::make('open')->label('Buka survei')->icon(Heroicon::OutlinedPlay)->color('success')
                ->visible(fn (Survey $record): bool => $manages() && $record->status === SurveyStatus::Draft)
                ->requiresConfirmation()->modalDescription('Karyawan yang dituju mendapat pemberitahuan. Pertanyaan tidak bisa diubah lagi setelah dibuka.')
                ->action(function (Survey $record, SurveyService $service): void {
                    $service->open($record, auth()->user());
                    Notification::make()->title('Survei dibuka')->success()->send();
                }),
            Action::make('close')->label('Tutup survei')->icon(Heroicon::OutlinedStop)->color('gray')
                ->visible(fn (Survey $record): bool => $manages() && $record->status === SurveyStatus::Open)
                ->requiresConfirmation()
                ->action(function (Survey $record, SurveyService $service): void {
                    $service->close($record, auth()->user());
                    Notification::make()->title('Survei ditutup')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSurveys::route('/'),
            'view' => ViewSurvey::route('/{record}'),
        ];
    }
}
