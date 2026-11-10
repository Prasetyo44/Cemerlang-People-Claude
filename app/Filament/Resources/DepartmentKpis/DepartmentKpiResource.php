<?php

namespace App\Filament\Resources\DepartmentKpis;

use App\Enums\KpiDirection;
use App\Enums\KpiSource;
use App\Filament\Resources\DepartmentKpis\Pages\ManageDepartmentKpis;
use App\Models\DepartmentKpi;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Daftar KPI tiap departemen (ukuran yang dipantau manajemen). Target dan realisasi bulanan diisi di halaman Laporan Departemen.
 */
class DepartmentKpiResource extends Resource
{
    protected static ?string $model = DepartmentKpi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'KPI departemen';

    protected static ?string $pluralModelLabel = 'KPI Departemen';

    protected static ?string $slug = 'kpi-departemen';

    protected static ?int $navigationSort = 15;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->columnSpanFull()->schema([
                Select::make('department_id')->label('Departemen')->relationship('department', 'name', fn (Builder $query) => $query->where('is_active', true))
                    ->searchable()->preload()->required(),
                TextInput::make('name')->label('Nama KPI')->required()->maxLength(150)->placeholder('Contoh: Omzet penjualan'),
                Select::make('source')->label('Angka realisasi')->options(KpiSource::class)->default(KpiSource::Manual)->required()->live()
                    ->afterStateUpdated(function (?KpiSource $state, Set $set): void {
                        if ($state?->defaults() !== null) {
                            [$unit, $direction] = $state->defaults();
                            $set('unit', $unit);
                            $set('direction', $direction);
                        }
                    })
                    ->helperText('Pilih "Otomatis" bila angkanya sudah ada di aplikasi (absensi, lembur, kunjungan, laporan teknisi).'),
                Select::make('direction')->label('Arah')
                    ->options([KpiDirection::Higher->value => KpiDirection::Higher->getLabel(), KpiDirection::Lower->value => KpiDirection::Lower->getLabel()])->default(KpiDirection::Higher)->required()
                    ->disabled(fn (Get $get): bool => self::sourceIsAutomatic($get('source')))->dehydrated(),
                TextInput::make('unit')->label('Satuan')->required()->maxLength(30)->placeholder('Rp, kg, %, order, jam')
                    ->disabled(fn (Get $get): bool => self::sourceIsAutomatic($get('source')))->dehydrated(),
                TextInput::make('weight')->label('Bobot')->numeric()->integer()->minValue(1)->maxValue(10)->default(1)->required()
                    ->helperText('KPI yang lebih penting diberi bobot lebih besar (1–10).'),
                TextInput::make('sort')->label('Urutan')->numeric()->integer()->minValue(0)->maxValue(999)->default(0),
                Toggle::make('is_active')->label('Dipakai')->default(true)->inline(false),
            ]),
            TextInput::make('description')->label('Keterangan / cara menghitung')->maxLength(500)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('department'))
            ->defaultGroup(Group::make('department.name')->label('Departemen')->titlePrefixedWithLabel(false))
            ->defaultSort('sort')
            ->emptyStateHeading('Belum ada KPI departemen')
            ->emptyStateDescription('Tekan "Pasang contoh KPI" untuk mengisi contoh KPI di setiap departemen, lalu sesuaikan.')
            ->emptyStateIcon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->columns([
                TextColumn::make('name')->label('KPI')->searchable()->description(fn (DepartmentKpi $record): ?string => $record->description),
                TextColumn::make('unit')->label('Satuan'),
                TextColumn::make('direction')->label('Arah')->badge()->color('gray'),
                TextColumn::make('source')->label('Realisasi')->badge()
                    ->color(fn (DepartmentKpi $record): string => $record->source->isAutomatic() ? 'info' : 'gray'),
                TextColumn::make('weight')->label('Bobot')->alignEnd(),
                IconColumn::make('is_active')->label('Dipakai')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department_id')->label('Departemen')->relationship('department', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Target dan realisasi KPI ini di semua bulan ikut terhapus. Bila hanya tidak dipakai lagi, matikan "Dipakai".'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDepartmentKpis::route('/'),
        ];
    }

    private static function sourceIsAutomatic(mixed $source): bool
    {
        $source = $source instanceof KpiSource ? $source : KpiSource::tryFrom((string) $source);

        return $source?->isAutomatic() ?? false;
    }
}
