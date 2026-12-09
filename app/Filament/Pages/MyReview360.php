<?php

namespace App\Filament\Pages;

use App\Enums\Review360Status;
use App\Models\Review360Participant;
use App\Models\Review360Rater;
use App\Models\User;
use App\Services\MenuAccess;
use App\Services\Review360Service;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Penilaian 360 milik karyawan yang login: rekan kerja yang perlu dinilai, dan hasil penilaian dirinya yang sudah terbit.
 */
class MyReview360 extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Pilihan nilai untuk setiap pertanyaan.
     *
     * @var array<int, string>
     */
    public const SCALE = [
        1 => '1 · Sangat kurang',
        2 => '2 · Kurang',
        3 => '3 · Cukup',
        4 => '4 · Baik',
        5 => '5 · Sangat baik',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $slug = 'penilaian-360-saya';

    protected static ?string $navigationLabel = 'Penilaian 360 Saya';

    protected static ?string $title = 'Penilaian 360 Saya';

    protected static ?int $navigationSort = 42;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->employee !== null && MenuAccess::allows($user, 'review_360');
    }

    public static function getNavigationBadge(): ?string
    {
        $employee = auth()->user()?->employee;

        if ($employee === null) {
            return null;
        }

        $count = Review360Rater::query()->where('rater_employee_id', $employee->id)->whereNull('submitted_at')
            ->whereHas('participant.cycle', fn (Builder $query) => $query->where('status', Review360Status::Open))->count();

        return $count > 0 ? (string) $count : null;
    }

    public function getSubheading(): ?string
    {
        return 'Nilai rekan kerja dengan jujur. Nama dan nilai Anda tidak pernah ditampilkan kepada yang dinilai, juga kepada HRD.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Perlu saya nilai')->schema([EmbeddedTable::make()]),
            View::make('filament.review360.my-results')->viewData(fn (): array => ['results' => $this->myResults()]),
        ]);
    }

    /**
     * @return list<array{cycle: string, published_at: string|null, result: array<string, mixed>}>
     */
    public function myResults(): array
    {
        $service = app(Review360Service::class);

        return Review360Participant::query()
            ->where('employee_id', auth()->user()->employee->id)
            ->whereHas('cycle', fn (Builder $query) => $query->where('status', Review360Status::Published))
            ->with(['cycle', 'raters'])
            ->latest('id')->limit(10)->get()
            ->map(fn (Review360Participant $participant): array => [
                'cycle' => $participant->cycle->name,
                'published_at' => $participant->cycle->published_at?->translatedFormat('j F Y'),
                'result' => $service->result($participant),
            ])->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Review360Rater::query()
                ->where('rater_employee_id', auth()->user()->employee->id)
                ->whereHas('participant.cycle', fn (Builder $query) => $query->where('status', Review360Status::Open))
                ->with(['participant.employee.department', 'participant.employee.position', 'participant.cycle']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('submitted_at is not null')->orderBy('id'))
            ->paginated(false)
            ->emptyStateHeading('Tidak ada yang perlu Anda nilai')
            ->emptyStateDescription('HRD akan memberi tahu bila Anda diminta menilai rekan kerja.')
            ->columns([
                TextColumn::make('participant.employee.name')->label('Yang dinilai')->weight('medium')
                    ->description(fn (Review360Rater $record): string => ($record->participant->employee->position?->name ?? '-').' · '.($record->participant->employee->department?->name ?? '-')),
                TextColumn::make('relation')->label('Anda sebagai')
                    ->formatStateUsing(fn (Review360Rater $record): string => match ($record->relation->value) {
                        'atasan' => 'Atasannya',
                        'rekan' => 'Rekan satu tim',
                        'bawahan' => 'Bawahannya',
                        default => 'Departemen terkait',
                    }),
                TextColumn::make('participant.cycle.name')->label('Putaran')
                    ->description(fn (Review360Rater $record): string => 'Batas '.$record->participant->cycle->deadline->translatedFormat('j M Y')),
                TextColumn::make('submitted_at')->label('Status')->badge()
                    ->state(fn (Review360Rater $record): string => $record->isSubmitted() ? 'Sudah diisi' : 'Belum diisi')
                    ->color(fn (Review360Rater $record): string => $record->isSubmitted() ? 'success' : 'warning'),
            ])
            ->recordActions([
                Action::make('fill')
                    ->label(fn (Review360Rater $record): string => $record->isSubmitted() ? 'Ubah' : 'Isi penilaian')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color(fn (Review360Rater $record): string => $record->isSubmitted() ? 'gray' : 'primary')
                    ->modalWidth('3xl')
                    ->modalHeading(fn (Review360Rater $record): string => 'Menilai '.$record->participant->employee->name)
                    ->modalDescription('1 = sangat kurang, 3 = cukup, 5 = sangat baik. Nilai sesuai yang Anda lihat sehari-hari, bukan suka atau tidak suka.')
                    ->fillForm(fn (Review360Rater $record): array => [
                        'answers' => (array) $record->answers,
                        'strengths' => $record->strengths,
                        'improvements' => $record->improvements,
                    ])
                    ->schema(fn (Review360Rater $record): array => [
                        ...collect($record->participant->cycle->questions)->map(fn (string $question, int $index) => ToggleButtons::make("answers.{$index}")
                            ->label(($index + 1).'. '.$question)
                            ->options(array_map(fn (string $label): string => explode(' · ', $label)[0], self::SCALE))
                            ->inline()->required())->all(),
                        Textarea::make('strengths')->label('Yang sudah baik (opsional)')->maxLength(1000),
                        Textarea::make('improvements')->label('Saran perbaikan (opsional)')->maxLength(1000),
                    ])
                    ->action(function (Review360Rater $record, array $data, Review360Service $service): void {
                        $service->submit($record, auth()->user(), $data['answers'] ?? [], $data['strengths'] ?? null, $data['improvements'] ?? null);
                        Notification::make()->title('Penilaian tersimpan. Terima kasih!')->success()->send();
                    }),
            ]);
    }
}
