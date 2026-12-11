<?php

namespace App\Filament\Resources\Trainings\RelationManagers;

use App\Enums\TrainingAttendance;
use App\Enums\TrainingStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Services\TrainingService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Peserta satu pelatihan. HRD menambah peserta selama pelatihan direncanakan, lalu mengunggah sertifikat setelah selesai.
 */
class ParticipantsRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Peserta';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function training(): Training
    {
        /** @var Training $training */
        $training = $this->getOwnerRecord();

        return $training;
    }

    private function manages(): bool
    {
        return TrainingService::canManage(auth()->user());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee.department', 'employee.position', 'certificate']))
            ->defaultSort('id')
            ->paginated([25, 50, 100, 'all'])
            ->emptyStateHeading('Belum ada peserta')
            ->emptyStateDescription('Klik "Tambah peserta". Bisa memilih orang satu per satu atau satu departemen sekaligus.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (TrainingParticipant $record): string => ($record->employee->position?->name ?? '-').' · '.($record->employee->department?->name ?? '-')),
                TextColumn::make('attendance')->label('Hasil')->badge()
                    ->formatStateUsing(fn (TrainingParticipant $record): string => $record->resultLabel())
                    ->color(fn (TrainingParticipant $record): string => $record->passed === false ? 'danger' : $record->attendance->getColor()),
                TextColumn::make('score')->label('Nilai')->placeholder('-'),
                TextColumn::make('certificate.expires_on')->label('Sertifikat')
                    ->state(fn (TrainingParticipant $record): ?string => match (true) {
                        $record->certificate === null => null,
                        $record->certificate->expires_on === null => 'Ada · seumur hidup',
                        default => 'Berlaku s.d. '.$record->certificate->expires_on->translatedFormat('j M Y'),
                    })
                    ->placeholder('-')
                    ->color(fn (TrainingParticipant $record): ?string => $record->certificate?->expires_on?->isPast() ? 'danger' : null),
                TextColumn::make('notes')->label('Catatan')->placeholder('-')->limit(40),
            ])
            ->headerActions([
                Action::make('add')->label('Tambah peserta')->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn (): bool => $this->manages() && $this->training()->status === TrainingStatus::Planned)
                    ->modalDescription('Peserta mendapat pemberitahuan di website dan HP, lalu diingatkan lagi menjelang hari pelatihan.')
                    ->schema([
                        Select::make('employee_ids')->label('Karyawan')->multiple()->searchable()
                            ->options(fn (): array => Employee::query()->where('is_active', true)->with('department')->orderBy('name')->get()
                                ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.' · '.($employee->department?->name ?? '-').')'])
                                ->all()),
                        Select::make('department_ids')->label('Atau semua karyawan di departemen')->multiple()->searchable()
                            ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->action(function (array $data, TrainingService $service): void {
                        $ids = Employee::query()->where('is_active', true)
                            ->where(fn (Builder $query) => $query->whereKey($data['employee_ids'] ?? [])->orWhereIn('department_id', $data['department_ids'] ?? []))
                            ->pluck('id')->all();
                        $added = $service->addParticipants($this->training(), $ids, auth()->user());
                        Notification::make()->title($added === 0 ? 'Tidak ada peserta baru (sudah terdaftar semua)' : $added.' peserta ditambahkan')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('certificate')
                    ->label(fn (TrainingParticipant $record): string => $record->certificate === null ? 'Unggah sertifikat' : 'Ganti sertifikat')
                    ->icon(Heroicon::OutlinedDocumentArrowUp)
                    ->visible(fn (TrainingParticipant $record): bool => $this->manages()
                        && $this->training()->status === TrainingStatus::Completed
                        && $record->attendance === TrainingAttendance::Attended
                        && $record->passed !== false)
                    ->modalDescription('Sertifikat disimpan di Dokumen karyawan (jenis Sertifikat). HRD diingatkan 30 hari sebelum habis berlaku.')
                    ->fillForm(function (): array {
                        $issued = $this->training()->ends_on;

                        return ['issued_on' => $issued->toDateString(), 'expires_on' => TrainingService::defaultExpiry($this->training(), $issued)?->toDateString()];
                    })
                    ->schema([
                        FileUpload::make('path')->label('File sertifikat (foto atau PDF)')
                            ->disk('local')->directory('dokumen-karyawan')->visibility('private')
                            ->storeFileNamesIn('original_name')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                            ->maxSize(5120)->required(),
                        TextInput::make('number')->label('Nomor sertifikat')->maxLength(60),
                        DatePicker::make('issued_on')->label('Tanggal terbit')->native(false)->required(),
                        DatePicker::make('expires_on')->label('Berlaku sampai')->native(false)->after('issued_on')
                            ->helperText('Kosongkan bila berlaku seumur hidup.'),
                    ])
                    ->action(function (TrainingParticipant $record, array $data, TrainingService $service): void {
                        $service->attachCertificate(
                            $record,
                            $data['path'],
                            $data['original_name'] ?? basename($data['path']),
                            $data['number'] ?? null,
                            CarbonImmutable::parse($data['issued_on']),
                            filled($data['expires_on'] ?? null) ? CarbonImmutable::parse($data['expires_on']) : null,
                            auth()->user(),
                        );
                        Notification::make()->title('Sertifikat disimpan di dokumen karyawan')->success()->send();
                    }),
                Action::make('openCertificate')->label('Buka')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->visible(fn (TrainingParticipant $record): bool => $record->certificate !== null && $this->manages())
                    ->url(fn (TrainingParticipant $record): string => route('employee-documents.show', $record->certificate), shouldOpenInNewTab: true),
                Action::make('remove')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (): bool => $this->manages() && $this->training()->status === TrainingStatus::Planned)
                    ->requiresConfirmation()
                    ->action(function (TrainingParticipant $record, TrainingService $service): void {
                        $service->removeParticipant($record, auth()->user());
                        Notification::make()->title('Peserta dihapus')->success()->send();
                    }),
            ]);
    }
}
