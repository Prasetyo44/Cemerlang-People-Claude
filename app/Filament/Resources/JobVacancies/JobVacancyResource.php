<?php

namespace App\Filament\Resources\JobVacancies;

use App\Enums\CandidateStage;
use App\Enums\EmploymentType;
use App\Filament\Resources\Candidates\CandidateResource;
use App\Filament\Resources\JobVacancies\Pages\ManageJobVacancies;
use App\Models\JobVacancy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Lowongan kerja. Lowongan yang dibuka tampil di halaman karir (/karir) dan bisa dilamar siapa saja tanpa login.
 */
class JobVacancyResource extends Resource
{
    protected static ?string $model = JobVacancy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'lowongan';

    protected static ?string $pluralModelLabel = 'Lowongan Kerja';

    protected static ?string $slug = 'lowongan';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->columnSpanFull()->schema([
                TextInput::make('title')->label('Nama posisi')->required()->maxLength(255)->placeholder('Contoh: Operator Produksi Tinta'),
                Select::make('employment_type')->label('Status kerja')->options(EmploymentType::class),
                Select::make('department_id')->label('Departemen')->relationship('department', 'name')->searchable()->preload(),
                Select::make('position_id')->label('Jabatan')->relationship('position', 'name')->searchable()->preload()
                    ->helperText('Dipakai saat pelamar yang diterima dibuatkan data karyawan.'),
                Select::make('branch_id')->label('Cabang')->relationship('branch', 'name')->searchable()->preload(),
                TextInput::make('location')->label('Lokasi kerja')->maxLength(255)->placeholder('Contoh: Pabrik Tangerang'),
                TextInput::make('quota')->label('Jumlah dibutuhkan')->numeric()->integer()->minValue(1)->maxValue(500)->default(1)->suffix('orang')->required(),
                DatePicker::make('closes_on')->label('Ditutup tanggal')->helperText('Kosongkan bila dibuka sampai ditutup manual.'),
            ]),
            Textarea::make('description')->label('Tugas dan tanggung jawab')->rows(4)->maxLength(3000)->columnSpanFull(),
            Textarea::make('requirements')->label('Syarat')->rows(4)->maxLength(3000)->columnSpanFull()
                ->helperText('Tulis satu syarat per baris.'),
            Toggle::make('is_open')->label('Tampil di halaman karir')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada lowongan')
            ->emptyStateDescription('Buat lowongan, lalu bagikan tautan halaman karir ke media sosial atau situs lowongan.')
            ->emptyStateIcon(Heroicon::OutlinedMegaphone)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('department')->withCount([
                'candidates',
                'candidates as in_process_count' => fn (Builder $query) => $query->whereNotIn('stage', [CandidateStage::Hired, CandidateStage::Rejected]),
                'candidates as hired_count' => fn (Builder $query) => $query->where('stage', CandidateStage::Hired),
            ]))
            ->columns([
                TextColumn::make('title')->label('Posisi')->weight('medium')->searchable()
                    ->description(fn (JobVacancy $record): ?string => collect([$record->department?->name, $record->employment_type?->getLabel()])->filter()->implode(' · ') ?: null),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (JobVacancy $record): string => $record->isAcceptingApplications() ? 'Dibuka' : 'Ditutup')
                    ->color(fn (string $state): string => $state === 'Dibuka' ? 'success' : 'gray')
                    ->description(fn (JobVacancy $record): ?string => $record->closes_on ? 'Sampai '.$record->closes_on->translatedFormat('j M Y') : null),
                TextColumn::make('candidates_count')->label('Pelamar')->alignEnd()
                    ->description(fn (JobVacancy $record): string => "{$record->in_process_count} diproses · {$record->hired_count}/{$record->quota} diterima"),
            ])
            ->recordActions([
                Action::make('candidates')->label('Pelamar')->icon(Heroicon::OutlinedUsers)->color('gray')
                    ->url(fn (JobVacancy $record): string => CandidateResource::getUrl('index', ['filters' => ['job_vacancy_id' => ['value' => $record->id]], 'tab' => 'semua'])),
                Action::make('open')->label('Halaman lamar')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->visible(fn (JobVacancy $record): bool => $record->isAcceptingApplications())
                    ->url(fn (JobVacancy $record): string => route('careers.show', $record), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make()->modalDescription('Pelamar lowongan ini tetap tersimpan di menu Rekrutmen.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageJobVacancies::route('/'),
        ];
    }
}
