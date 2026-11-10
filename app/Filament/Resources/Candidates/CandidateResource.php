<?php

namespace App\Filament\Resources\Candidates;

use App\Enums\CandidateStage;
use App\Filament\Resources\Candidates\Pages\ListCandidates;
use App\Filament\Resources\Candidates\Pages\ViewCandidate;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Attachment;
use App\Models\Candidate;
use App\Models\CandidateAssessment;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobVacancy;
use App\Services\RecruitmentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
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
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use UnitEnum;

class CandidateResource extends Resource
{
    protected static ?string $model = Candidate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'kandidat';

    protected static ?string $pluralModelLabel = 'Rekrutmen';

    protected static ?string $slug = 'rekrutmen';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 42;

    /**
     * Isian data kandidat, dipakai saat mencatat lamaran dan saat mengubah data.
     *
     * @return array<int, mixed>
     */
    public static function detailFields(): array
    {
        return [
            Grid::make(3)->schema([
                Select::make('job_vacancy_id')->label('Lowongan')->columnSpan(2)
                    ->options(fn (): array => JobVacancy::query()->latest()->pluck('title', 'id')->all())
                    ->searchable()->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $vacancy = $state ? JobVacancy::query()->find($state) : null;

                        if ($vacancy !== null) {
                            $set('position_applied', $vacancy->title);
                            $set('department_id', $vacancy->department_id);
                        }
                    }),
                DatePicker::make('applied_on')->label('Tanggal lamaran')->default(today())->maxDate(today())->required(),
                TextInput::make('name')->label('Nama kandidat')->required()->maxLength(255),
                TextInput::make('email')->label('Email')->email()->maxLength(255),
                TextInput::make('phone')->label('No. HP / WhatsApp')->tel()->maxLength(30),
                TextInput::make('position_applied')->label('Posisi yang dilamar')->required()->maxLength(255),
                Select::make('department_id')->label('Departemen')
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                TextInput::make('source')->label('Sumber lamaran')->placeholder('Jobfair, referensi, situs lowongan…')->maxLength(100),
                DatePicker::make('birth_date')->label('Tanggal lahir')->maxDate(today()->subYears(15)),
                Select::make('last_education')->label('Pendidikan terakhir')->options(RecruitmentService::EDUCATION),
                TextInput::make('school_major')->label('Jurusan')->maxLength(150),
                Textarea::make('address')->label('Alamat')->rows(2)->maxLength(500)->columnSpan(3),
                Textarea::make('experience')->label('Pengalaman kerja')->rows(3)->maxLength(3000)->columnSpan(3),
            ]),
            Textarea::make('notes')->label('Catatan HRD')->maxLength(2000),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::detailFields());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kandidat')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('position_applied')->label('Posisi')
                    ->helperText(fn (Candidate $record): ?string => collect([$record->department?->name, $record->vacancy ? 'Lowongan: '.$record->vacancy->title : null])->filter()->implode(' · ') ?: null),
                TextEntry::make('stage')->label('Tahap')->badge(),
                TextEntry::make('applied_on')->label('Tanggal lamaran')->date('j M Y')->helperText(fn (Candidate $record): ?string => $record->source),
                TextEntry::make('email')->label('Email')->placeholder('-'),
                TextEntry::make('phone')->label('No. HP')->placeholder('-'),
                TextEntry::make('birth_date')->label('Tanggal lahir')->placeholder('-')->date('j M Y')
                    ->helperText(fn (Candidate $record): ?string => $record->birth_date ? $record->birth_date->age.' tahun' : null),
                TextEntry::make('last_education')->label('Pendidikan')->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => RecruitmentService::EDUCATION[$state] ?? (string) $state)
                    ->helperText(fn (Candidate $record): ?string => $record->school_major),
                TextEntry::make('address')->label('Alamat')->placeholder('-'),
                TextEntry::make('experience')->label('Pengalaman kerja')->placeholder('-')->columnSpanFull(),
                TextEntry::make('planned_join_date')->label('Mulai bekerja')->date('j M Y')
                    ->visible(fn (Candidate $record): bool => $record->stage === CandidateStage::Hired),
                TextEntry::make('employee.nik')->label('Data karyawan')->placeholder('Belum dibuat')
                    ->visible(fn (Candidate $record): bool => $record->stage === CandidateStage::Hired)
                    ->url(fn (Candidate $record): ?string => $record->employee_id ? EmployeeResource::getUrl('view', ['record' => $record->employee_id]) : null),
                TextEntry::make('rejection_reason')->label('Alasan ditolak')
                    ->visible(fn (Candidate $record): bool => $record->stage === CandidateStage::Rejected),
                TextEntry::make('notes')->label('Catatan')->placeholder('-')->columnSpanFull(),
                TextEntry::make('attachments')->label('Berkas lamaran')->columnSpanFull()
                    ->state(fn (Candidate $record): array => $record->attachments
                        ->map(fn (Attachment $attachment): string => '<a class="underline" target="_blank" href="'.e(route('attachments.show', $attachment)).'">'.e($attachment->original_name).'</a>')
                        ->all())
                    ->html()->listWithLineBreaks()->placeholder('Belum ada'),
            ]),
            Section::make('Tes dan wawancara')->columnSpanFull()
                ->visible(fn (Candidate $record): bool => $record->assessments->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('assessments')->hiddenLabel()->columns(4)->schema([
                        TextEntry::make('title')->label('Jadwal')->weight('medium')
                            ->helperText(fn (CandidateAssessment $record): string => $record->scheduled_at->translatedFormat('l, j M Y H:i')),
                        TextEntry::make('assessor')->label('Penguji')->placeholder('-'),
                        TextEntry::make('result')->label('Hasil')->badge()
                            ->state(fn (CandidateAssessment $record): string => $record->resultLabel())
                            ->color(fn (CandidateAssessment $record): string => match ($record->result) {
                                'lulus' => 'success',
                                'tidak_lulus' => 'danger',
                                'dipertimbangkan' => 'warning',
                                default => 'gray',
                            })
                            ->helperText(fn (CandidateAssessment $record): ?string => $record->score !== null ? "Nilai {$record->score}" : null),
                        TextEntry::make('notes')->label('Catatan')->placeholder('-'),
                    ]),
                ]),
            Section::make('Riwayat')->columnSpanFull()->schema([
                RepeatableEntry::make('events')->hiddenLabel()->contained(false)->schema([
                    TextEntry::make('action')->hiddenLabel()->weight('medium')
                        ->helperText(fn ($record): string => $record->actor_name.' · '.$record->created_at->translatedFormat('j M Y H:i')),
                    TextEntry::make('note')->hiddenLabel()->placeholder('-'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('applied_on', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['department', 'assessments']))
            ->emptyStateHeading('Belum ada kandidat')
            ->emptyStateIcon(Heroicon::OutlinedUserPlus)
            ->columns([
                TextColumn::make('name')->label('Kandidat')->weight('medium')->searchable(['name', 'email', 'phone'])
                    ->description(fn (Candidate $record): ?string => $record->phone ?? $record->email),
                TextColumn::make('position_applied')->label('Posisi')->searchable()
                    ->description(fn (Candidate $record): ?string => $record->department?->name),
                TextColumn::make('applied_on')->label('Lamaran')->date('j M Y')->sortable()
                    ->description(fn (Candidate $record): ?string => $record->source),
                TextColumn::make('stage')->label('Tahap')->badge()
                    ->description(fn (Candidate $record): ?string => ($pending = $record->pendingAssessment()) !== null
                        ? $pending->title.' '.$pending->scheduled_at->translatedFormat('j M H:i')
                        : null),
            ])
            ->filters([
                SelectFilter::make('job_vacancy_id')->label('Lowongan')
                    ->options(fn (): array => JobVacancy::query()->latest()->pluck('title', 'id')->all()),
                SelectFilter::make('stage')->label('Tahap')->options(CandidateStage::class),
            ])
            ->recordUrl(fn (Candidate $record): string => self::getUrl('view', ['record' => $record]));
    }

    public static function registerAction(): Action
    {
        return Action::make('create')
            ->label('Catat kandidat')
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalWidth('3xl')
            ->visible(fn (): bool => auth()->user()->isHrd())
            ->schema([
                ...self::detailFields(),
                FileUpload::make('files')->label('CV dan berkas lamaran (opsional)')->multiple()->maxFiles(RecruitmentService::MAX_FILES)
                    ->maxSize(4096)->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->storeFiles(false),
            ])
            ->action(function (array $data, RecruitmentService $service, Action $action): void {
                $files = array_values(array_filter((array) ($data['files'] ?? []), fn ($file): bool => $file instanceof UploadedFile));
                $candidate = $service->register($data, $files, auth()->user());
                Notification::make()->title("{$candidate->name} dicatat")->success()->send();
                $action->redirect(self::getUrl('view', ['record' => $candidate]));
            });
    }

    /**
     * @return array<int, Action>
     */
    public static function workflowActions(): array
    {
        $service = fn (): RecruitmentService => app(RecruitmentService::class);
        $stageIs = fn (Get $get, CandidateStage $stage): bool => ($get('stage') instanceof CandidateStage ? $get('stage') : CandidateStage::tryFrom((string) $get('stage'))) === $stage;

        return [
            Action::make('move')->label('Pindah tahap')->icon(Heroicon::OutlinedArrowRight)->color('primary')
                ->visible(fn (Candidate $record): bool => $service()->canMove($record, auth()->user()))
                ->schema([
                    Select::make('stage')->label('Tahap baru')->options(CandidateStage::class)->required()->live(),
                    Grid::make(2)->visible(fn (Get $get): bool => $stageIs($get, CandidateStage::Test) || $stageIs($get, CandidateStage::Interview))
                        ->schema(self::scheduleFields($stageIs)),
                    DatePicker::make('planned_join_date')->label('Rencana mulai bekerja')->required()
                        ->visible(fn (Get $get): bool => $stageIs($get, CandidateStage::Hired)),
                    TextInput::make('rejection_reason')->label('Alasan ditolak')->required()->maxLength(255)
                        ->visible(fn (Get $get): bool => $stageIs($get, CandidateStage::Rejected)),
                    Textarea::make('note')->label('Catatan')->maxLength(1000),
                ])
                ->action(function (Candidate $record, array $data) use ($service): void {
                    $service()->move($record, auth()->user(), $data);
                    Notification::make()->title('Tahap kandidat diperbarui')->success()->send();
                }),
            Action::make('addSchedule')->label('Tambah jadwal')->icon(Heroicon::OutlinedCalendarDays)->color('gray')
                ->visible(fn (Candidate $record): bool => $record->stage->needsSchedule() && $service()->canMove($record, auth()->user()))
                ->modalDescription('Misalnya tes praktik setelah psikotes, atau wawancara kedua dengan Kepala Bagian/Direksi.')
                ->schema(fn (Candidate $record): array => [Grid::make(2)->schema(self::scheduleFields(fn (Get $get, CandidateStage $stage): bool => $stage === $record->stage))])
                ->action(function (Candidate $record, array $data) use ($service): void {
                    $service()->addSchedule($record, auth()->user(), $data);
                    Notification::make()->title('Jadwal ditambahkan')->success()->send();
                }),
            Action::make('recordResult')->label('Isi hasil')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                ->visible(fn (Candidate $record): bool => $record->pendingAssessment() !== null && auth()->user()->isHrd() && ! $record->stage->isClosed())
                ->fillForm(fn (Candidate $record): array => ['assessment_id' => $record->pendingAssessment()?->id])
                ->schema(fn (Candidate $record): array => [
                    Select::make('assessment_id')->label('Tes / wawancara')->required()
                        ->options($record->assessments->reject(fn (CandidateAssessment $assessment): bool => $assessment->hasResult())
                            ->mapWithKeys(fn (CandidateAssessment $assessment): array => [$assessment->id => $assessment->title.' · '.$assessment->scheduled_at->translatedFormat('j M Y H:i')])
                            ->all()),
                    Grid::make(2)->schema([
                        TextInput::make('score')->label('Nilai (0–100)')->numeric()->integer()->minValue(0)->maxValue(100)
                            ->helperText('Boleh kosong untuk wawancara.'),
                        Select::make('result')->label('Hasil')->options(CandidateAssessment::RESULTS)
                            ->helperText('Kosongkan untuk ditentukan dari nilai lulus di Pengaturan Umum.'),
                    ]),
                    Textarea::make('notes')->label('Catatan penguji')->maxLength(2000),
                ])
                ->action(function (Candidate $record, array $data) use ($service): void {
                    $assessment = $record->assessments()->whereKey($data['assessment_id'])->firstOrFail();
                    $service()->recordResult($assessment, auth()->user(), $data);
                    Notification::make()->title('Hasil disimpan')->success()->send();
                }),
            Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')
                ->visible(fn (Candidate $record): bool => $record->whatsappNumber() !== null && auth()->user()->isHrd())
                ->url(fn (Candidate $record): ?string => $service()->whatsappUrl($record), shouldOpenInNewTab: true),
            Action::make('createEmployee')->label('Buat data karyawan')->icon(Heroicon::OutlinedIdentification)->color('success')
                ->visible(fn (Candidate $record): bool => $record->stage === CandidateStage::Hired && $record->employee_id === null && auth()->user()->can('create', Employee::class))
                ->url(fn (Candidate $record): string => EmployeeResource::getUrl('create', ['kandidat' => $record->id])),
            EditAction::make()->label('Ubah data')->color('gray'),
            DeleteAction::make()->label('Hapus')
                ->modalDescription('Hapus data pelamar yang tidak lagi diperlukan, misalnya setelah masa simpan berkas lewat.'),
        ];
    }

    /**
     * Isian jadwal tes atau wawancara.
     *
     * @param  callable(Get, CandidateStage): bool  $stageIs
     * @return array<int, mixed>
     */
    private static function scheduleFields(callable $stageIs): array
    {
        return [
            TextInput::make('title')->label('Nama tes / wawancara')->maxLength(120)->columnSpanFull()
                ->placeholder(fn (Get $get): string => $stageIs($get, CandidateStage::Test) ? 'Contoh: Psikotes, Tes praktik warna, Tes tertulis' : 'Contoh: Wawancara HRD, Wawancara user'),
            DateTimePicker::make('scheduled_at')->label('Jadwal')->seconds(false)->required(),
            TextInput::make('assessor')->label('Penguji / pewawancara')->required()->maxLength(255),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCandidates::route('/'),
            'view' => ViewCandidate::route('/{record}'),
        ];
    }
}
