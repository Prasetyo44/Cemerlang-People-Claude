<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Enums\AttendanceMode;
use App\Enums\EmploymentType;
use App\Models\Employee;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data diri')
                    ->columns(2)
                    ->schema([
                        TextInput::make('nik')->label('NIK karyawan')->required()->maxLength(30)->unique(ignoreRecord: true),
                        TextInput::make('name')->label('Nama lengkap')->required(),
                        TextInput::make('email')->label('Email')->email(),
                        TextInput::make('phone')->label('No. HP')->tel(),
                        Select::make('gender')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan']),
                        DatePicker::make('birth_date')->label('Tanggal lahir'),
                    ]),
                Section::make('Penempatan')
                    ->columns(2)
                    ->schema([
                        Select::make('branch_id')->label('Cabang')->relationship('branch', 'name')->preload()->required(),
                        Select::make('department_id')->label('Departemen / bagian')->relationship('department', 'name')->searchable()->preload()->required(),
                        Select::make('position_id')->label('Jabatan')->relationship('position', 'name')->searchable()->preload()->required(),
                        Select::make('supervisor_id')->label('Atasan langsung')
                            ->relationship('supervisor', 'name', fn (Builder $query, ?Employee $record) => $query->where('is_active', true)->when($record, fn (Builder $query) => $query->whereKeyNot($record->id)))
                            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->name} ({$record->position?->name})")
                            ->searchable()
                            ->preload()
                            ->helperText('Dipakai untuk alur approval. Kosongkan hanya untuk pimpinan tertinggi.'),
                        Select::make('employment_type')->label('Status kerja')->options(EmploymentType::class)->default(EmploymentType::Permanent)->required()->live(),
                        DatePicker::make('join_date')->label('Tanggal masuk')->required(),
                        DatePicker::make('contract_end_date')->label('Kontrak berakhir')
                            ->visible(fn (Get $get): bool => self::isContract($get('employment_type')))
                            ->required(fn (Get $get): bool => self::isContract($get('employment_type')))
                            ->after('join_date')
                            ->helperText('HRD dan atasan diingatkan 30 dan 7 hari sebelumnya.'),
                        DatePicker::make('probation_end_date')->label('Masa percobaan berakhir')->after('join_date')
                            ->helperText('Opsional. HRD diingatkan 7 hari sebelumnya untuk evaluasi.'),
                        DatePicker::make('resign_date')->label('Tanggal keluar'),
                        Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
                    ]),
                Section::make('Absensi')
                    ->columns(3)
                    ->schema([
                        Select::make('attendance_mode')->label('Cara absen')->options(AttendanceMode::class)->default(AttendanceMode::Machine)->required()
                            ->helperText('Mesin + GPS: absen di mesin seperti biasa, tetapi bila mesin bermasalah bisa absen masuk dan pulang lewat GPS aplikasi.'),
                        Select::make('shift_id')->label('Shift')->relationship('shift', 'name')->preload(),
                        TextInput::make('machine_pin')->label('ID di mesin absensi')->maxLength(30)->unique(ignoreRecord: true)
                            ->rules([Rule::unique('security_guards', 'machine_pin')])
                            ->validationMessages(['unique' => 'ID mesin ini sudah dipakai karyawan atau petugas security lain.'])
                            ->helperText('Nomor karyawan di mesin Magic Fiface. Scan lama dengan ID ini otomatis terhubung.'),
                    ]),
            ]);
    }

    private static function isContract(mixed $state): bool
    {
        return ($state instanceof EmploymentType ? $state : EmploymentType::tryFrom((string) $state)) === EmploymentType::Contract;
    }
}
