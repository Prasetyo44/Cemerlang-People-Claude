<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    /**
     * @var array<string, string>
     */
    public const ROLE_LABELS = [
        User::ROLE_SUPER_ADMIN => 'Tim IT (super admin)',
        User::ROLE_HRD => 'HRD',
        User::ROLE_DIRECTOR => 'Direksi',
        User::ROLE_FINANCE => 'Finance',
        User::ROLE_MAINTENANCE => 'Teknisi Maintenance',
        User::ROLE_SECURITY => 'Security Pihak Ketiga',
        User::ROLE_EMPLOYEE => 'Karyawan',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Akun')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Nama')->required(),
                        TextInput::make('email')->label('Email')->email()->required()->unique(ignoreRecord: true),
                        TextInput::make('password')->label('Kata sandi')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Kosongkan jika tidak ingin mengganti.' : null),
                        Select::make('roles')->label('Peran')
                            ->relationship('roles', 'name')
                            ->getOptionLabelFromRecordUsing(fn ($record): string => self::ROLE_LABELS[$record->name] ?? $record->name)
                            ->multiple()
                            ->preload()
                            ->required(),
                        Toggle::make('is_active')->label('Aktif')->default(true)
                            ->helperText('Akun nonaktif tidak bisa masuk ke panel maupun aplikasi HP.'),
                    ]),
            ]);
    }
}
