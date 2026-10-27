<?php

namespace App\Filament\Resources\Employees\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EmployeeInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data diri')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('nik')->label('NIK'),
                        TextEntry::make('name')->label('Nama'),
                        TextEntry::make('email')->label('Email')->placeholder('-'),
                        TextEntry::make('phone')->label('No. HP')->placeholder('-'),
                        TextEntry::make('join_date')->label('Tanggal masuk')->date('d M Y'),
                        TextEntry::make('employment_type')->label('Status kerja')->badge(),
                    ]),
                Section::make('Penempatan & absensi')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('branch.name')->label('Cabang'),
                        TextEntry::make('department.name')->label('Departemen'),
                        TextEntry::make('position.name')->label('Jabatan'),
                        TextEntry::make('supervisor.name')->label('Atasan langsung')->placeholder('-'),
                        TextEntry::make('attendance_mode')->label('Cara absen')->badge(),
                        TextEntry::make('shift.name')->label('Shift')->placeholder('-'),
                        TextEntry::make('machine_pin')->label('ID mesin')->placeholder('-'),
                        TextEntry::make('user.email')->label('Akun login')->placeholder('Belum dibuat'),
                        IconEntry::make('is_active')->label('Aktif')->boolean(),
                    ]),
            ]);
    }
}
