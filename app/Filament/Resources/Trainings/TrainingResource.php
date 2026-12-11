<?php

namespace App\Filament\Resources\Trainings;

use App\Enums\TrainingAttendance;
use App\Enums\TrainingStatus;
use App\Enums\TrainingType;
use App\Filament\Resources\Trainings\Pages\ListTrainings;
use App\Filament\Resources\Trainings\Pages\ViewTraining;
use App\Filament\Resources\Trainings\RelationManagers\ParticipantsRelationManager;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use App\Services\TrainingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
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
 * Pelatihan karyawan: rencana, peserta, kehadiran, hasil, dan sertifikat. Diatur HRD.
 */
class TrainingResource extends Resource
{
    protected static ?string $model = Training::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'pelatihan';

    protected static ?string $pluralModelLabel = 'Pelatihan';

    protected static ?string $navigationLabel = 'Pelatihan';

    protected static ?string $slug = 'pelatihan';

    protected static ?int $navigationSort = 43;

    /**
     * @return Builder<Training>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return TrainingService::scopeVisibleTo(parent::getEloquentQuery(), $user)->withCount([
            'participants',
            'participants as attended_count' => fn (Builder $query) => $query->where('attendance', TrainingAttendance::Attended),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Nama pelatihan')->placeholder('Contoh: K3 Dasar / Operator Forklift / Service Excellence')->required()->maxLength(150)->columnSpanFull(),
            Select::make('type')->label('Jenis')->options(TrainingType::class)->default(TrainingType::Internal)->required(),
            TextInput::make('provider')->label('Pengajar / lembaga')->maxLength(150),
            DatePicker::make('starts_on')->label('Tanggal mulai')->native(false)->required()->live(),
            DatePicker::make('ends_on')->label('Tanggal selesai')->native(false)->required()->afterOrEqual('starts_on')
                ->default(fn (Get $get): mixed => $get('starts_on')),
            TimePicker::make('start_time')->label('Jam mulai')->seconds(false),
            TextInput::make('hours')->label('Lama pelatihan')->numeric()->minValue(0.5)->maxValue(1000)->step(0.5)->suffix('jam')->required()
                ->helperText('Dipakai untuk menghitung total jam pelatihan tiap karyawan per tahun.'),
            TextInput::make('location')->label('Tempat')->maxLength(150),
            TextInput::make('certificate_valid_months')->label('Sertifikat berlaku')->numeric()->integer()->minValue(1)->maxValue(240)->suffix('bulan')
                ->helperText('Kosongkan bila tidak ada sertifikat atau berlaku seumur hidup. HRD diingatkan 30 hari sebelum habis.'),
            Textarea::make('description')->label('Materi / keterangan')->rows(3)->maxLength(2000)->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge()
                    ->helperText(fn (Training $record): ?string => $record->status === TrainingStatus::Cancelled ? 'Alasan: '.$record->cancel_reason : null),
                TextEntry::make('date')->label('Tanggal')->state(fn (Training $record): string => $record->dateLabel())
                    ->helperText(fn (Training $record): ?string => $record->start_time ? 'Mulai jam '.$record->start_time : null),
                TextEntry::make('hours')->label('Lama')->suffix(' jam'),
                TextEntry::make('participants_summary')->label('Peserta')
                    ->state(fn (Training $record): string => $record->status === TrainingStatus::Completed
                        ? $record->participants()->where('attendance', TrainingAttendance::Attended)->count().' hadir dari '.$record->participants()->count().' orang'
                        : $record->participants()->count().' orang'),
                TextEntry::make('type')->label('Jenis')->badge()->color('gray'),
                TextEntry::make('provider')->label('Pengajar / lembaga')->placeholder('-'),
                TextEntry::make('location')->label('Tempat')->placeholder('-'),
                TextEntry::make('certificate_valid_months')->label('Sertifikat berlaku')->placeholder('Tidak ada / seumur hidup')->suffix(' bulan'),
                TextEntry::make('description')->label('Materi / keterangan')->placeholder('-')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->emptyStateHeading('Belum ada pelatihan')
            ->emptyStateDescription('Klik "Rencanakan pelatihan", lalu tambahkan peserta. Setelah selesai, catat kehadiran dan unggah sertifikatnya.')
            ->columns([
                TextColumn::make('title')->label('Pelatihan')->weight('medium')->searchable()->wrap()
                    ->description(fn (Training $record): string => collect([$record->type->getLabel(), $record->provider])->filter()->implode(' · ')),
                TextColumn::make('starts_on')->label('Tanggal')->sortable()
                    ->formatStateUsing(fn (Training $record): string => $record->dateLabel())
                    ->description(fn (Training $record): string => rtrim(rtrim(number_format($record->hours, 1, ',', ''), '0'), ',').' jam'),
                TextColumn::make('participants_count')->label('Peserta')
                    ->formatStateUsing(fn (Training $record): string => $record->status === TrainingStatus::Completed
                        ? $record->attended_count.' hadir / '.$record->participants_count
                        : $record->participants_count.' orang'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(TrainingStatus::class),
                SelectFilter::make('type')->label('Jenis')->options(TrainingType::class),
            ])
            ->recordUrl(fn (Training $record): string => self::getUrl('view', ['record' => $record]));
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $manages = fn (): bool => TrainingService::canManage(auth()->user());

        return [
            Action::make('complete')
                ->label(fn (Training $record): string => $record->status === TrainingStatus::Completed ? 'Ubah hasil' : 'Catat hasil & selesaikan')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('success')
                ->visible(fn (Training $record): bool => $manages() && $record->status !== TrainingStatus::Cancelled && ! $record->starts_on->isAfter(today()) && $record->participants()->exists())
                ->modalHeading(fn (Training $record): string => 'Hasil pelatihan · '.$record->title)
                ->modalDescription('Isi kehadiran tiap peserta. Lulus dan nilai boleh dikosongkan bila pelatihan tanpa ujian.')
                ->modalWidth('4xl')
                ->fillForm(fn (Training $record): array => ['results' => $record->participants()->with('employee')->get()
                    ->sortBy('employee.name')
                    ->map(fn (TrainingParticipant $participant): array => [
                        'id' => $participant->id,
                        'name' => $participant->employee->name,
                        'attendance' => $participant->attendance === TrainingAttendance::Registered ? TrainingAttendance::Attended->value : $participant->attendance->value,
                        'passed' => $participant->passed === null ? '' : ($participant->passed ? '1' : '0'),
                        'score' => $participant->score,
                        'notes' => $participant->notes,
                    ])->values()->all()])
                ->schema([
                    Repeater::make('results')->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)->columns(4)
                        ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                        ->schema([
                            Hidden::make('id'),
                            Hidden::make('name'),
                            Select::make('attendance')->label('Kehadiran')->required()->live()
                                ->options([TrainingAttendance::Attended->value => 'Hadir', TrainingAttendance::Absent->value => 'Tidak hadir']),
                            Select::make('passed')->label('Hasil')->options(['' => 'Tanpa ujian', '1' => 'Lulus', '0' => 'Tidak lulus'])->selectablePlaceholder(false)->default('')
                                ->visible(fn (Get $get): bool => $get('attendance') === TrainingAttendance::Attended->value),
                            TextInput::make('score')->label('Nilai')->numeric()->integer()->minValue(0)->maxValue(100)
                                ->visible(fn (Get $get): bool => $get('attendance') === TrainingAttendance::Attended->value),
                            TextInput::make('notes')->label('Catatan')->maxLength(255),
                        ]),
                ])
                ->action(function (Training $record, array $data, TrainingService $service): void {
                    $results = collect($data['results'] ?? [])->mapWithKeys(fn (array $row): array => [(int) $row['id'] => $row])->all();
                    $service->complete($record, $results, auth()->user());
                    Notification::make()->title('Hasil pelatihan disimpan. Unggah sertifikat peserta bila ada.')->success()->send();
                }),
            EditAction::make()->label('Ubah')->visible(fn (Training $record): bool => $manages() && $record->status === TrainingStatus::Planned),
            Action::make('cancel')->label('Batalkan')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn (Training $record): bool => $manages() && $record->status === TrainingStatus::Planned)
                ->modalDescription('Peserta mendapat pemberitahuan pembatalan.')
                ->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(3)->maxLength(500)])
                ->action(function (Training $record, array $data, TrainingService $service): void {
                    $service->cancel($record, $data['reason'], auth()->user());
                    Notification::make()->title('Pelatihan dibatalkan')->success()->send();
                }),
            DeleteAction::make()->label('Hapus'),
        ];
    }

    public static function createAction(): Action
    {
        return Action::make('create')
            ->label('Rencanakan pelatihan')
            ->icon(Heroicon::OutlinedAcademicCap)
            ->visible(fn (): bool => TrainingService::canManage(auth()->user()))
            ->modalHeading('Pelatihan baru')
            ->modalWidth('3xl')
            ->schema(fn (Schema $schema): Schema => self::form($schema))
            ->action(function (array $data, TrainingService $service, Action $action): void {
                $training = $service->create($data, auth()->user());
                Notification::make()->title('Pelatihan dibuat. Tambahkan pesertanya.')->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $training]));
            });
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
            'index' => ListTrainings::route('/'),
            'view' => ViewTraining::route('/{record}'),
        ];
    }
}
