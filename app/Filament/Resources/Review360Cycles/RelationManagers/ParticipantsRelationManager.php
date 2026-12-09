<?php

namespace App\Filament\Resources\Review360Cycles\RelationManagers;

use App\Enums\Review360Relation;
use App\Enums\Review360Status;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Review360Cycle;
use App\Models\Review360Participant;
use App\Models\Review360Rater;
use App\Services\Review360Service;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Karyawan yang dinilai dalam satu putaran, beserta penilainya. HRD bisa mengubah usulan penilai sebelum dan selama penilaian.
 * Kolom hanya menunjukkan berapa penilai yang sudah mengisi, tidak pernah nilai per orang.
 */
class ParticipantsRelationManager extends RelationManager
{
    protected static string $relationship = 'participants';

    protected static ?string $title = 'Karyawan yang dinilai';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function cycle(): Review360Cycle
    {
        /** @var Review360Cycle $cycle */
        $cycle = $this->getOwnerRecord();

        return $cycle;
    }

    private function editable(): bool
    {
        return Review360Service::canManage(auth()->user()) && in_array($this->cycle()->status, [Review360Status::Draft, Review360Status::Open], true);
    }

    /**
     * @return array<int, string>
     */
    private static function employeeOptions(): array
    {
        return Employee::query()->where('is_active', true)->with('department')->orderBy('name')->get()
            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->name.' ('.$employee->nik.' · '.($employee->department?->name ?? '-').')'])
            ->all();
    }

    public function table(Table $table): Table
    {
        $number = fn (?float $value): string => $value === null ? '-' : str_replace('.', ',', number_format($value, 2, '.', ''));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee.department', 'employee.position', 'raters.rater']))
            ->defaultSort('id')
            ->paginated([25, 50, 100, 'all'])
            ->emptyStateHeading('Belum ada karyawan yang dinilai')
            ->emptyStateDescription('Klik "Tambah karyawan". Penilai diusulkan otomatis dari atasan, rekan dengan atasan yang sama, dan bawahan langsung.')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->weight('medium')->searchable()
                    ->description(fn (Review360Participant $record): string => ($record->employee->position?->name ?? '-').' · '.($record->employee->department?->name ?? '-')),
                TextColumn::make('raters_summary')->label('Penilai (sudah mengisi / dipilih)')->listWithLineBreaks()
                    ->state(fn (Review360Participant $record): array => collect(Review360Relation::cases())
                        ->map(function (Review360Relation $relation) use ($record): ?string {
                            $members = $record->raters->filter(fn (Review360Rater $rater): bool => $rater->relation === $relation);

                            return $members->isEmpty() ? null : $relation->getLabel().': '.$members->filter->isSubmitted()->count().'/'.$members->count();
                        })->filter()->values()->all() ?: ['Belum ada penilai']),
                TextColumn::make('score')->label('Nilai akhir')->placeholder('Dihitung saat ditutup')
                    ->formatStateUsing(fn (?float $state): string => $number($state))
                    ->description(fn (Review360Participant $record): ?string => Review360Service::label($record->score)),
            ])
            ->headerActions([
                Action::make('add')->label('Tambah karyawan')->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn (): bool => $this->editable())
                    ->modalDescription('Pilih karyawan satu per satu atau satu departemen sekaligus. Penilai diusulkan otomatis dan bisa diubah sesudahnya.')
                    ->schema([
                        Select::make('employee_ids')->label('Karyawan')->multiple()->searchable()->options(fn (): array => self::employeeOptions()),
                        Select::make('department_ids')->label('Atau semua karyawan di departemen')->multiple()->searchable()
                            ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->action(function (array $data, Review360Service $service): void {
                        $employees = Employee::query()->where('is_active', true)
                            ->where(fn (Builder $query) => $query->whereKey($data['employee_ids'] ?? [])->orWhereIn('department_id', $data['department_ids'] ?? []))
                            ->with('supervisor')->orderBy('name')->get();
                        $added = $service->addParticipants($this->cycle(), $employees, auth()->user());
                        Notification::make()->title($added.' karyawan ditambahkan. Cek penilainya sebelum mulai.')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('raters')->label('Atur penilai')->icon(Heroicon::OutlinedUsers)
                    ->visible(fn (): bool => $this->editable())
                    ->modalHeading(fn (Review360Participant $record): string => 'Penilai untuk '.$record->employee->name)
                    ->modalDescription('Satu orang hanya boleh di satu kelompok, dan karyawan tidak menilai dirinya sendiri. Penilai yang sudah mengisi tidak bisa dihapus.')
                    ->fillForm(fn (Review360Participant $record): array => collect(Review360Relation::cases())
                        ->mapWithKeys(fn (Review360Relation $relation): array => [$relation->value => $record->raters->where('relation', $relation)->pluck('rater_employee_id')->all()])
                        ->all())
                    ->schema(fn (Review360Participant $record): array => collect(Review360Relation::cases())
                        ->map(fn (Review360Relation $relation) => Select::make($relation->value)
                            ->label($relation->getLabel().' · bobot '.rtrim(rtrim(number_format((float) ($this->cycle()->weights[$relation->value] ?? 0), 2, ',', ''), '0'), ',').'%')
                            ->multiple()->searchable()
                            ->options(fn (): array => collect(self::employeeOptions())->except($record->employee_id)->all())
                            ->helperText($relation->needsMinimumRaters() ? 'Hasil kelompok ini tampil bila minimal '.$this->cycle()->min_raters.' orang sudah mengisi.' : null))
                        ->all())
                    ->action(function (Review360Participant $record, array $data, Review360Service $service): void {
                        $service->setRaters($record, $data, auth()->user());
                        Notification::make()->title('Penilai disimpan')->success()->send();
                    }),
                Action::make('result')->label('Hasil')->icon(Heroicon::OutlinedChartBar)->color('gray')
                    ->modalHeading(fn (Review360Participant $record): string => 'Hasil 360 · '.$record->employee->name)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (Review360Participant $record, Review360Service $service) => view('filament.review360.result', ['result' => $service->result($record)])),
                Action::make('remove')->label('Hapus')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (Review360Participant $record): bool => $this->editable() && $record->raters->every(fn (Review360Rater $rater): bool => ! $rater->isSubmitted()))
                    ->requiresConfirmation()
                    ->action(function (Review360Participant $record, Review360Service $service): void {
                        $service->removeParticipant($record, auth()->user());
                        Notification::make()->title('Karyawan dihapus dari putaran')->success()->send();
                    }),
            ]);
    }
}
