<?php

namespace App\Filament\Resources\EmployeePayrollProfiles;

use App\Enums\EmploymentType;
use App\Enums\PtkpStatus;
use App\Enums\TaxMethod;
use App\Filament\Resources\EmployeePayrollProfiles\Pages\ManageEmployeePayrollProfiles;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class EmployeePayrollProfileResource extends Resource
{
    protected static ?string $model = EmployeePayrollProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $modelLabel = 'data gaji';

    protected static ?string $pluralModelLabel = 'Data Gaji Karyawan';

    protected static ?string $navigationLabel = 'Data Gaji';

    protected static ?string $slug = 'data-gaji';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        $money = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(1_000_000_000)->prefix('Rp')->default(0)->required();

        return $schema
            ->columns(2)
            ->components([
                Select::make('employee_id')->label('Karyawan')
                    ->relationship('employee', 'name', fn (Builder $query) => $query->where('is_active', true)->orderBy('name'))
                    ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->name} ({$record->nik}) · {$record->employment_type?->getLabel()}")
                    ->searchable(['name', 'nik'])
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit')
                    ->required()
                    ->columnSpanFull(),
                Section::make('Pendapatan')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        $money('base_salary', 'Gaji pokok sebulan')->helperText('Untuk karyawan tetap/kontrak.'),
                        $money('daily_wage', 'Upah per hari hadir')->helperText('Untuk Harian Lepas, dibayar mingguan. Kosong/0 = tarif bawaan di Pengaturan Umum (Rp150.000).'),
                        $money('fixed_allowance', 'Tunjangan tetap per periode'),
                        $money('overtime_hourly_rate', 'Tarif lembur per jam')->helperText('Dikali jam lembur dan pengali (misal ×2 hari Minggu).'),
                    ]),
                Section::make('Pajak & BPJS')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('ptkp_status')->label('Status PTKP')->options(PtkpStatus::class)->default(PtkpStatus::Tk0)->required(),
                        Select::make('tax_method')->label('PPh 21')->options(TaxMethod::class)->default(TaxMethod::Ter)->required(),
                        TextInput::make('npwp')->label('NPWP / NIK pajak')->maxLength(30),
                        Toggle::make('bpjs_health')->label('BPJS Kesehatan'),
                        Toggle::make('bpjs_employment')->label('BPJS TK (JHT, JKK, JKM)'),
                        Toggle::make('bpjs_pension')->label('BPJS Jaminan Pensiun'),
                    ]),
                Section::make('Rekening transfer')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('bank_account_number')->label('Nomor rekening BCA')->regex('/^\d{10}$/')
                            ->validationMessages(['regex' => 'Nomor rekening BCA terdiri dari 10 angka.']),
                        TextInput::make('bank_account_name')->label('Nama pemilik rekening')->maxLength(100),
                    ]),
                Toggle::make('is_included')->label('Ikut dibuatkan slip gaji')->default(true),
                Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee.department'))
            ->defaultSort('employee.name')
            ->columns([
                TextColumn::make('employee.name')->label('Karyawan')->searchable()->sortable()
                    ->description(fn (EmployeePayrollProfile $record): string => $record->employee->nik.' · '.$record->employee->department?->name),
                TextColumn::make('employee.employment_type')->label('Status')->badge(),
                TextColumn::make('base_salary')->label('Gaji pokok / upah harian')
                    ->state(fn (EmployeePayrollProfile $record): string => $record->employee->employment_type === EmploymentType::DailyWorker
                        ? 'Rp'.number_format($record->daily_wage, 0, ',', '.').' /hari'
                        : 'Rp'.number_format($record->base_salary, 0, ',', '.')),
                TextColumn::make('fixed_allowance')->label('Tunjangan')->money('IDR', locale: 'id', decimalPlaces: 0),
                TextColumn::make('ptkp_status')->label('PTKP'),
                TextColumn::make('bank_account_number')->label('Rekening')->placeholder('Belum diisi')->color(fn ($state): ?string => $state ? null : 'danger'),
                IconColumn::make('is_included')->label('Ikut slip')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department')->label('Departemen')->relationship('employee.department', 'name')->preload(),
                TernaryFilter::make('bank_account_number')->label('Rekening')->nullable()
                    ->trueLabel('Sudah diisi')->falseLabel('Belum diisi'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEmployeePayrollProfiles::route('/'),
        ];
    }
}
