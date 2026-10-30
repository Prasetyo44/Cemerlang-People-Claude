<?php

namespace App\Filament\Resources\PerformanceReviews;

use App\Enums\KpiDirection;
use App\Enums\PerformanceReviewStatus;
use App\Filament\Resources\PerformanceReviews\Pages\ListPerformanceReviews;
use App\Filament\Resources\PerformanceReviews\Pages\ViewPerformanceReview;
use App\Models\Employee;
use App\Models\KpiTemplate;
use App\Models\PerformanceReview;
use App\Models\PerformanceReviewLine;
use App\Models\User;
use App\Policies\PerformanceReviewPolicy;
use App\Services\PerformanceReviewService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

class PerformanceReviewResource extends Resource
{
    protected static ?string $model = PerformanceReview::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'penilaian kinerja';

    protected static ?string $pluralModelLabel = 'Penilaian Kinerja';

    protected static ?string $slug = 'penilaian-kinerja';

    protected static ?int $navigationSort = 40;

    /**
     * @return Builder<PerformanceReview>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee.department', 'template', 'reviewer']);

        if ($user !== null && PerformanceReviewPolicy::seesAll($user)) {
            return $query;
        }

        $employeeId = $user?->employee?->id ?? 0;
        $reviewable = $user === null ? [] : self::reviewableEmployees($user)->pluck('id')->all();

        return $query->where(fn (Builder $query) => $query
            ->whereIn('employee_id', $reviewable)
            ->orWhere(fn (Builder $query) => $query->where('employee_id', $employeeId)->where('status', PerformanceReviewStatus::Published)));
    }

    /**
     * Karyawan aktif yang boleh dinilai pengguna: semua untuk HRD, bawahan di semua jenjang untuk atasan.
     *
     * @return Collection<int, Employee>
     */
    public static function reviewableEmployees(User $user): Collection
    {
        $all = Employee::query()->where('is_active', true)->with('supervisor', 'position')->orderBy('name')->get();

        return $all->filter(fn (Employee $employee): bool => PerformanceReviewService::canReview($user, $employee))->values();
    }

    public static function infolist(Schema $schema): Schema
    {
        $number = fn (?float $value): string => $value === null ? '-' : rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');

        return $schema->components([
            Section::make('Ringkasan')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('employee.name')->label('Karyawan')
                    ->helperText(fn (PerformanceReview $record): string => $record->employee->nik.' · '.($record->employee->department?->name ?? '-')),
                TextEntry::make('period')->label('Periode')->state(fn (PerformanceReview $record): string => $record->periodLabel())
                    ->helperText(fn (PerformanceReview $record): string => $record->template->name),
                TextEntry::make('score')->label('Skor total')->placeholder('Belum lengkap')->size('lg')->weight('bold')
                    ->formatStateUsing(fn (?float $state): string => $number($state))
                    ->helperText(fn (PerformanceReview $record): ?string => $record->gradeLabel()),
                TextEntry::make('status')->label('Status')->badge()
                    ->helperText(fn (PerformanceReview $record): string => 'Penilai: '.($record->reviewer?->employee?->name ?? $record->reviewer?->name ?? '-')),
            ]),
            Section::make('Indikator')->columnSpanFull()->schema([
                RepeatableEntry::make('lines')->hiddenLabel()->columns(5)->schema([
                    TextEntry::make('name')->label('Indikator')->weight('medium')->columnSpan(2)
                        ->helperText(fn (PerformanceReviewLine $record): string => 'Bukti: '.$record->evidence_source),
                    TextEntry::make('target')->label('Target')
                        ->formatStateUsing(fn (PerformanceReviewLine $record): string => $number($record->target).' '.$record->unit)
                        ->helperText(fn (PerformanceReviewLine $record): string => 'Bobot '.$number($record->weight).'%'),
                    TextEntry::make('actual')->label('Capaian')->placeholder('Belum diisi')
                        ->formatStateUsing(fn (PerformanceReviewLine $record): string => $number($record->actual).' '.$record->unit)
                        ->helperText(fn (PerformanceReviewLine $record): ?string => $record->evidence_note),
                    TextEntry::make('score')->label('Skor')->placeholder('-')
                        ->formatStateUsing(fn (?float $state): string => $number($state)),
                ]),
            ]),
            Section::make('Catatan penilai')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('strengths')->label('Kekuatan')->placeholder('-'),
                TextEntry::make('improvements')->label('Perlu ditingkatkan')->placeholder('-'),
                TextEntry::make('note')->hiddenLabel()->columnSpanFull()->color('gray')
                    ->state('Indeks: A ≥110 · B ≥100 · C ≥85 · D ≥70 · E di bawah 70. Hasil penilaian tidak mengubah gaji atau payroll secara otomatis.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('Belum ada penilaian kinerja')
            ->emptyStateDescription('Atasan atau HRD membuat penilaian dari rancangan KPI. Karyawan melihatnya setelah diterbitkan.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (PerformanceReview $record): ?string => $record->employee->department?->name),
                TextColumn::make('period_year')->label('Periode')->sortable()
                    ->formatStateUsing(fn (PerformanceReview $record): string => $record->periodLabel())
                    ->description(fn (PerformanceReview $record): string => $record->template->name),
                TextColumn::make('score')->label('Skor')->placeholder('-')->sortable()
                    ->description(fn (PerformanceReview $record): ?string => $record->gradeLabel()),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(PerformanceReviewStatus::class),
                SelectFilter::make('grade')->label('Indeks')->options(array_combine(array_keys(PerformanceReview::GRADES), array_keys(PerformanceReview::GRADES))),
            ])
            ->recordUrl(fn (PerformanceReview $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function createAction(): Action
    {
        return Action::make('create')
            ->label('Buat penilaian')
            ->icon(Heroicon::OutlinedChartBar)
            ->modalHeading('Penilaian kinerja baru')
            ->modalDescription('Indikator disalin dari rancangan KPI. Capaian diisi setelah ini.')
            ->schema([
                Select::make('employee_id')->label('Karyawan')->required()->searchable()->live()
                    ->options(fn (): array => self::reviewableEmployees(auth()->user())
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->name} ({$employee->nik})"])->all()),
                Select::make('kpi_template_id')->label('Rancangan KPI')->required()->live()
                    ->options(fn (Get $get): array => KpiTemplate::query()->where('is_active', true)
                        ->where(fn (Builder $query) => $query->whereNull('department_id')
                            ->orWhere('department_id', Employee::find($get('employee_id'))?->department_id ?? 0))
                        ->orderBy('name')->pluck('name', 'id')->all()),
                Grid::make(2)->schema([
                    TextInput::make('period_year')->label('Tahun')->integer()->minValue(2000)->maxValue(2100)->default(now()->year)->required()->live(),
                    Select::make('period_number')->label('Periode')->required()
                        ->options(fn (Get $get): array => KpiTemplate::find($get('kpi_template_id'))?->period_type->periodOptions((int) ($get('period_year') ?: now()->year)) ?? []),
                ]),
            ])
            ->action(function (array $data, PerformanceReviewService $service, Action $action): void {
                $review = $service->create(
                    Employee::query()->findOrFail($data['employee_id']),
                    KpiTemplate::query()->findOrFail($data['kpi_template_id']),
                    (int) $data['period_year'],
                    (int) $data['period_number'],
                    auth()->user(),
                );
                Notification::make()->title('Penilaian dibuat, silakan isi capaiannya')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $review]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $service = fn (): PerformanceReviewService => app(PerformanceReviewService::class);

        return [
            Action::make('fill')->label('Isi capaian')->icon(Heroicon::OutlinedPencilSquare)->color('primary')
                ->visible(fn (PerformanceReview $record): bool => $service()->canEdit($record, auth()->user()))
                ->modalWidth('4xl')
                ->fillForm(fn (PerformanceReview $record): array => [
                    'actuals' => $record->lines->mapWithKeys(fn (PerformanceReviewLine $line): array => [$line->id => ['actual' => $line->actual, 'evidence_note' => $line->evidence_note]])->all(),
                    'strengths' => $record->strengths,
                    'improvements' => $record->improvements,
                ])
                ->schema(fn (PerformanceReview $record): array => [
                    ...$record->lines->map(fn (PerformanceReviewLine $line) => Grid::make(3)->schema([
                        TextInput::make("actuals.{$line->id}.actual")->label($line->name)
                            ->numeric()->minValue($line->direction === KpiDirection::Rating ? 1 : 0)->maxValue($line->direction === KpiDirection::Rating ? 5 : null)
                            ->suffix($line->unit)
                            ->helperText('Target '.rtrim(rtrim(number_format($line->target, 2, ',', '.'), '0'), ',').' · '.$line->direction->getLabel()),
                        TextInput::make("actuals.{$line->id}.evidence_note")->label('Catatan bukti')->maxLength(500)->columnSpan(2),
                    ]))->all(),
                    Textarea::make('strengths')->label('Kekuatan')->maxLength(2000),
                    Textarea::make('improvements')->label('Perlu ditingkatkan')->maxLength(2000),
                ])
                ->action(function (PerformanceReview $record, array $data) use ($service): void {
                    $service()->saveActuals($record, auth()->user(), $data['actuals'] ?? [], $data['strengths'] ?? null, $data['improvements'] ?? null);
                    Notification::make()->title('Capaian disimpan')->success()->send();
                }),
            Action::make('publish')->label('Terbitkan')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
                ->visible(fn (PerformanceReview $record): bool => $service()->canEdit($record, auth()->user()))
                ->requiresConfirmation()
                ->modalDescription('Karyawan akan bisa melihat hasil ini dan menerima notifikasi.')
                ->action(function (PerformanceReview $record) use ($service): void {
                    $service()->publish($record, auth()->user());
                    Notification::make()->title('Penilaian diterbitkan')->success()->send();
                }),
            Action::make('reopen')->label('Buka kembali')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                ->visible(fn (PerformanceReview $record): bool => auth()->user()->isHrd() && $record->status === PerformanceReviewStatus::Published)
                ->requiresConfirmation()
                ->action(function (PerformanceReview $record) use ($service): void {
                    $service()->reopen($record, auth()->user());
                    Notification::make()->title('Penilaian kembali menjadi draf')->success()->send();
                }),
            DeleteAction::make()->label('Hapus draf'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPerformanceReviews::route('/'),
            'view' => ViewPerformanceReview::route('/{record}'),
        ];
    }
}
