<?php

namespace App\Filament\Resources\Departments;

use App\Filament\Resources\Departments\Pages\ManageDepartments;
use App\Models\Department;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $modelLabel = 'departemen';

    protected static ?string $pluralModelLabel = 'Departemen & Bagian';

    protected static ?string $slug = 'departemen';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('Kode')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->label('Nama')->required(),
                Select::make('parent_id')->label('Bagian dari departemen')->relationship('parent', 'name')->searchable()->preload()
                    ->helperText('Isi jika ini sebuah bagian, misal QC Tinta bagian dari Tinta.'),
                Toggle::make('is_active')->label('Aktif')->default(true),
                Toggle::make('can_request_purchase')->label('Semua jabatan boleh mengajukan purchase')
                    ->helperText('Contoh: IT, Digital Marketing. Kepala ke atas selalu boleh. Tetap perlu persetujuan Kepala dan GM/Direksi.'),
                Toggle::make('is_sales_team')->label('Tim sales')
                    ->helperText('Tampil sebagai tim di halaman Pantauan Sales, misal Sales Industri dan Sales Retail.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable(),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('parent.name')->label('Bagian dari')->placeholder('-'),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('can_request_purchase')->label('Ajukan purchase')->boolean()->toggleable(),
                IconColumn::make('is_sales_team')->label('Tim sales')->boolean()->toggleable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDepartments::route('/'),
        ];
    }
}
