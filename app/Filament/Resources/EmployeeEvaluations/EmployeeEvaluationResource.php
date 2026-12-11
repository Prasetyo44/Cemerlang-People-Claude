<?php

namespace App\Filament\Resources\EmployeeEvaluations;

use App\Enums\EvaluationKind;
use App\Enums\EvaluationOutcome;
use App\Enums\EvaluationStatus;
use App\Filament\Resources\EmployeeEvaluations\Pages\ListEmployeeEvaluations;
use App\Filament\Resources\EmployeeEvaluations\Pages\ViewEmployeeEvaluation;
use App\Models\Employee;
use App\Models\EmployeeEvaluation;
use App\Services\EmployeeEvaluationService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Evaluasi akhir masa percobaan dan akhir kontrak: atasan menilai, Direksi memutuskan, HRD menindaklanjuti.
 */
class EmployeeEvaluationResource extends Resource
{
    protected static ?string $model = EmployeeEvaluation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'evaluasi karyawan';

    protected static ?string $pluralModelLabel = 'Evaluasi Percobaan & Kontrak';

    protected static ?string $navigationLabel = 'Evaluasi Percobaan & Kontrak';

    protected static ?string $slug = 'evaluasi-karyawan';

    protected static ?int $navigationSort = 45;

    /**
     * @return Builder<EmployeeEvaluation>
     */
    public static function getEloquentQuery(): Builder
    {
        return EmployeeEvaluationService::scopeVisibleTo(parent::getEloquentQuery(), auth()->user())
            ->with(['employee.position', 'employee.department', 'evaluator', 'decider']);
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $query = EmployeeEvaluation::query();

        if (EmployeeEvaluationService::canDecide($user)) {
            $query->where('status', EvaluationStatus::AwaitingDecision);
        } elseif ($user?->employee !== null) {
            $query->where('status', EvaluationStatus::AwaitingSupervisor)->where('evaluator_id', $user->employee->id);
        } else {
            return null;
        }

        $count = $query->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('kind')->label('Jenis')->badge(),
                TextEntry::make('due_date')->label('Berakhir')->date('j F Y'),
                TextEntry::make('evaluator.name')->label('Penilai')->placeholder('Belum ada (HRD)'),
                TextEntry::make('employee.name')->label('Karyawan')
                    ->helperText(fn (EmployeeEvaluation $record): string => collect([$record->employee->nik, $record->employee->position?->name, $record->employee->department?->name])->filter()->implode(' · ')),
                TextEntry::make('employee.join_date')->label('Tanggal masuk')->date('j F Y'),
            ]),
            Section::make('Penilaian atasan')->columns(3)->columnSpanFull()
                ->visible(fn (EmployeeEvaluation $record): bool => $record->submitted_at !== null)
                ->schema([
                    TextEntry::make('scores')->label('Nilai (1-5)')->state(fn (EmployeeEvaluation $record): array => $record->scoreLines())->listWithLineBreaks(),
                    TextEntry::make('average')->label('Rata-rata')->numeric(1)->size('lg')->weight('bold'),
                    TextEntry::make('recommendation')->label('Rekomendasi atasan')->badge()
                        ->suffix(fn (EmployeeEvaluation $record): string => $record->recommended_months ? ' · '.$record->recommended_months.' bulan' : ''),
                    TextEntry::make('strengths')->label('Kelebihan')->placeholder('-')->columnSpan(2),
                    TextEntry::make('submitted_at')->label('Diisi')->dateTime('j M Y, H:i'),
                    TextEntry::make('improvements')->label('Catatan perbaikan / alasan')->placeholder('-')->columnSpanFull(),
                ]),
            Section::make('Keputusan')->columns(3)->columnSpanFull()
                ->visible(fn (EmployeeEvaluation $record): bool => $record->decision !== null || $record->status === EvaluationStatus::Cancelled)
                ->schema([
                    TextEntry::make('decision')->label('Keputusan Direksi')->badge()->placeholder('-')
                        ->suffix(fn (EmployeeEvaluation $record): string => $record->decision_months ? ' · '.$record->decision_months.' bulan' : ''),
                    TextEntry::make('decider.name')->label('Diputuskan oleh')->placeholder('-')
                        ->helperText(fn (EmployeeEvaluation $record): ?string => $record->decided_at?->translatedFormat('j M Y, H:i')),
                    TextEntry::make('decision_note')->label('Catatan')->placeholder('-'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_date')
            ->emptyStateHeading('Belum ada evaluasi')
            ->emptyStateDescription('Evaluasi muncul otomatis menjelang akhir masa percobaan atau akhir kontrak karyawan.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (EmployeeEvaluation $record): string => collect([$record->employee->position?->name, $record->employee->department?->name])->filter()->implode(' · ')),
                TextColumn::make('kind')->label('Jenis')->badge(),
                TextColumn::make('due_date')->label('Berakhir')->date('j M Y')->sortable(),
                TextColumn::make('evaluator.name')->label('Penilai')->placeholder('HRD'),
                TextColumn::make('average')->label('Rata-rata')->numeric(1)->placeholder('-'),
                TextColumn::make('recommendation')->label('Rekomendasi')->badge()->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(EvaluationStatus::class),
                SelectFilter::make('kind')->label('Jenis')->options(EvaluationKind::class),
            ])
            ->recordUrl(fn (EmployeeEvaluation $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function openAction(): Action
    {
        return Action::make('open')
            ->label('Buat evaluasi')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => EmployeeEvaluationService::canManage(auth()->user()))
            ->modalDescription('Biasanya tidak perlu: evaluasi dibuat otomatis dari tanggal akhir percobaan/kontrak di data karyawan. Pakai ini bila tanggalnya belum tercatat.')
            ->schema([
                Select::make('employee_id')->label('Karyawan')->searchable()->required()
                    ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.')'])->all()),
                Select::make('kind')->label('Jenis')->options(EvaluationKind::class)->required()->default(EvaluationKind::Probation->value),
                DatePicker::make('due_date')->label('Tanggal berakhir')->native(false)->required()->default(today()->addDays(14)),
            ])
            ->action(function (array $data, EmployeeEvaluationService $service, Action $action): void {
                $kind = $data['kind'] instanceof EvaluationKind ? $data['kind'] : EvaluationKind::from($data['kind']);
                $evaluation = $service->open(Employee::query()->findOrFail($data['employee_id']), $kind, CarbonImmutable::parse($data['due_date']), auth()->user());
                Notification::make()->title('Evaluasi dibuat dan penilai diberi tahu')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $evaluation]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $scale = [1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5'];
        $outcomeOptions = fn (EmployeeEvaluation $record): array => collect($record->kind->outcomes())->mapWithKeys(fn (EvaluationOutcome $outcome): array => [$outcome->value => $outcome->getLabel()])->all();
        $needsMonths = fn (Get $get, string $field): bool => filled($get($field)) && ($get($field) instanceof EvaluationOutcome ? $get($field) : EvaluationOutcome::from($get($field)))->needsMonths();

        return [
            Action::make('fill')->label('Isi evaluasi')->icon(Heroicon::OutlinedPencilSquare)->color('primary')
                ->visible(fn (EmployeeEvaluation $record): bool => EmployeeEvaluationService::canFill(auth()->user(), $record))
                ->modalDescription('Nilai 1 = sangat kurang, 2 = kurang, 3 = cukup, 4 = baik, 5 = sangat baik. Hasil hanya dilihat HRD dan Direksi.')
                ->modalWidth('2xl')
                ->schema(fn (EmployeeEvaluation $record): array => [
                    ...collect((array) $record->criteria)->map(fn (string $criterion, int $index) => ToggleButtons::make('scores.'.$index)->label($criterion)->options($scale)->inline()->required())->all(),
                    Textarea::make('strengths')->label('Kelebihan')->rows(2)->maxLength(1000),
                    Textarea::make('improvements')->label('Catatan perbaikan / alasan')->helperText('Wajib bila rekomendasi "Tidak dilanjutkan".')->rows(2)->maxLength(1000),
                    Select::make('recommendation')->label('Rekomendasi')->options($outcomeOptions($record))->required()->live(),
                    TextInput::make('months')->label('Lama perpanjangan (bulan)')->numeric()->minValue(1)->maxValue(EmployeeEvaluationService::MAX_MONTHS)
                        ->visible(fn (Get $get): bool => $needsMonths($get, 'recommendation'))->required(fn (Get $get): bool => $needsMonths($get, 'recommendation')),
                ])
                ->action(function (EmployeeEvaluation $record, array $data, EmployeeEvaluationService $service): void {
                    $service->submit($record, auth()->user(), (array) $data['scores'], $data['recommendation'], filled($data['months'] ?? null) ? (int) $data['months'] : null, $data['strengths'] ?? null, $data['improvements'] ?? null);
                    Notification::make()->title('Evaluasi terkirim ke Direksi')->success()->send();
                }),
            Action::make('decide')->label('Putuskan')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (EmployeeEvaluation $record): bool => EmployeeEvaluationService::canDecide(auth()->user()) && $record->status === EvaluationStatus::AwaitingDecision)
                ->fillForm(fn (EmployeeEvaluation $record): array => ['decision' => $record->recommendation?->value, 'months' => $record->recommended_months])
                ->schema(fn (EmployeeEvaluation $record): array => [
                    Select::make('decision')->label('Keputusan')->options($outcomeOptions($record))->required()->live(),
                    TextInput::make('months')->label('Lama perpanjangan (bulan)')->numeric()->minValue(1)->maxValue(EmployeeEvaluationService::MAX_MONTHS)
                        ->visible(fn (Get $get): bool => $needsMonths($get, 'decision'))->required(fn (Get $get): bool => $needsMonths($get, 'decision')),
                    Textarea::make('note')->label('Catatan')->helperText('Wajib bila keputusan berbeda dari rekomendasi atasan.')->rows(2)->maxLength(1000),
                ])
                ->action(function (EmployeeEvaluation $record, array $data, EmployeeEvaluationService $service): void {
                    $service->decide($record, auth()->user(), $data['decision'], filled($data['months'] ?? null) ? (int) $data['months'] : null, $data['note'] ?? null);
                    Notification::make()->title('Keputusan disimpan. HRD diberi tahu untuk menindaklanjuti.')->success()->send();
                }),
            Action::make('reassign')->label('Ganti penilai')->icon(Heroicon::OutlinedUserCircle)->color('gray')
                ->visible(fn (EmployeeEvaluation $record): bool => EmployeeEvaluationService::canManage(auth()->user()) && $record->status === EvaluationStatus::AwaitingSupervisor)
                ->schema([
                    Select::make('evaluator_id')->label('Penilai baru')->searchable()->required()
                        ->options(fn (EmployeeEvaluation $record): array => Employee::query()->where('is_active', true)->whereKeyNot($record->employee_id)->orderBy('name')->get()
                            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.')'])->all()),
                ])
                ->action(function (EmployeeEvaluation $record, array $data, EmployeeEvaluationService $service): void {
                    $service->reassign($record, Employee::query()->findOrFail($data['evaluator_id']), auth()->user());
                    Notification::make()->title('Penilai diganti dan diberi tahu')->success()->send();
                }),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedNoSymbol)->color('gray')
                ->visible(fn (EmployeeEvaluation $record): bool => EmployeeEvaluationService::canManage(auth()->user()) && in_array($record->status, [EvaluationStatus::AwaitingSupervisor, EvaluationStatus::AwaitingDecision], true))
                ->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(3)->maxLength(1000)])
                ->action(function (EmployeeEvaluation $record, array $data, EmployeeEvaluationService $service): void {
                    $service->cancel($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Evaluasi dibatalkan')->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeeEvaluations::route('/'),
            'view' => ViewEmployeeEvaluation::route('/{record}'),
        ];
    }
}
