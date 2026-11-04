<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Models\Employee;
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
                        TextEntry::make('contract_end_date')->label('Kontrak berakhir')->date('d M Y')
                            ->visible(fn (Employee $record): bool => $record->contract_end_date !== null)
                            ->color(fn (Employee $record): ?string => $record->contract_end_date?->isBefore(today()->addDays(30)) ? 'danger' : null)
                            ->helperText(fn (Employee $record): ?string => $record->contract_end_date?->isFuture() ? 'Sisa '.(int) today()->diffInDays($record->contract_end_date).' hari' : null),
                        TextEntry::make('probation_end_date')->label('Masa percobaan berakhir')->date('d M Y')
                            ->visible(fn (Employee $record): bool => $record->probation_end_date !== null),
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
