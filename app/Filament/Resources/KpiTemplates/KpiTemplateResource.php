<?php

namespace App\Filament\Resources\KpiTemplates;

use App\Enums\KpiDirection;
use App\Enums\KpiPeriodType;
use App\Filament\Resources\KpiTemplates\Pages\CreateKpiTemplate;
use App\Filament\Resources\KpiTemplates\Pages\EditKpiTemplate;
use App\Filament\Resources\KpiTemplates\Pages\ListKpiTemplates;
use App\Models\Department;
use App\Models\KpiTemplate;
use App\Services\KpiPresets;
use App\Services\PerformanceReviewService;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class KpiTemplateResource extends Resource
{
    protected static ?string $model = KpiTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Karyawan';

    protected static ?string $modelLabel = 'rancangan KPI';

    protected static ?string $pluralModelLabel = 'Rancangan KPI';

    protected static ?string $slug = 'rancangan-kpi';

    protected static ?int $navigationSort = 41;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Rancangan')->columns(4)->columnSpanFull()->schema([
                TextInput::make('name')->label('Nama rancangan')->required()->minLength(3)->maxLength(120)->columnSpan(2),
                Select::make('department_id')->label('Departemen')->placeholder('Semua departemen')
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('period_type')->label('Periode penilaian')->options(KpiPeriodType::class)->default(KpiPeriodType::Quarterly)->required(),
                Select::make('preset')->label('Isi indikator dari contoh')->dehydrated(false)->live()->columnSpan(2)
                    ->placeholder('Pilih jenis departemen')
                    ->helperText('Mengganti daftar indikator di bawah dengan contoh dari aplikasi lama. Sesuaikan target dengan kondisi nyata.')
                    ->options([
                        'umum' => 'Umum', 'sales' => 'Sales/Marketing', 'gudang' => 'Gudang', 'produksi' => 'Produksi',
                        'qc' => 'QC/Laboratorium', 'hrd' => 'HRD/GA', 'finance' => 'Finance', 'purchasing' => 'Purchasing', 'maintenance' => 'Maintenance/IT',
                    ])
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($state !== null) {
                            $set('metrics', collect(KpiPresets::forDepartment($state))->mapWithKeys(fn (array $metric): array => [(string) Str::uuid() => $metric])->all());
                        }
                    }),
                Toggle::make('is_active')->label('Aktif dipakai menilai')->default(true)->inline(false),
            ]),
            Section::make('Indikator')
                ->description(fn (Get $get): string => 'Total bobot: '.collect($get('metrics') ?? [])->sum(fn (array $metric): float => (float) ($metric['weight'] ?? 0)).'% (harus 100%).')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('metrics')->hiddenLabel()->relationship()->orderColumn('sort')
                        ->minItems(1)->maxItems(20)->defaultItems(1)->addActionLabel('Tambah indikator')->columns(6)->live()
                        ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            $message = PerformanceReviewService::validateMetrics(array_values((array) $value));

                            if ($message !== null) {
                                $fail($message);
                            }
                        }])
                        ->schema([
                            TextInput::make('name')->label('Indikator')->required()->minLength(3)->maxLength(160)->columnSpan(3),
                            Select::make('direction')->label('Arah')->options(KpiDirection::class)->default(KpiDirection::Higher)->required()->columnSpan(2),
                            TextInput::make('weight')->label('Bobot %')->numeric()->minValue(1)->maxValue(100)->required(),
                            TextInput::make('target')->label('Target')->numeric()->minValue(0.01)->required(),
                            TextInput::make('unit')->label('Satuan')->required()->maxLength(50),
                            TextInput::make('evidence_source')->label('Sumber bukti')->required()->minLength(3)->maxLength(500)->columnSpan(4),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading('Belum ada rancangan KPI')
            ->emptyStateDescription('Buat rancangan per departemen, lalu atasan menilai bawahannya setiap periode.')
            ->columns([
                TextColumn::make('name')->label('Rancangan')->weight('medium')->searchable(),
                TextColumn::make('department.name')->label('Departemen')->placeholder('Semua departemen'),
                TextColumn::make('period_type')->label('Periode'),
                TextColumn::make('metrics_count')->label('Indikator')->counts('metrics'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKpiTemplates::route('/'),
            'create' => CreateKpiTemplate::route('/buat'),
            'edit' => EditKpiTemplate::route('/{record}/ubah'),
        ];
    }
}
