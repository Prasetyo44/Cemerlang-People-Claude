<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Akun')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('Nama'),
                        TextEntry::make('email')->label('Email'),
                        TextEntry::make('roles.name')->label('Peran')->badge()
                            ->formatStateUsing(fn (string $state): string => UserForm::ROLE_LABELS[$state] ?? $state),
                        TextEntry::make('employee.name')->label('Data karyawan')->placeholder('Tidak terhubung'),
                        TextEntry::make('device.device_name')->label('HP terdaftar')->placeholder('Belum ada'),
                        IconEntry::make('is_active')->label('Aktif')->boolean(),
                    ]),
            ]);
    }
}
