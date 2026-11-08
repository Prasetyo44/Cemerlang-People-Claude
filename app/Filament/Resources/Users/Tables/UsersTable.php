<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['roles', 'employee']))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('employee.nik')->label('NIK')->placeholder('-')->searchable(),
                TextColumn::make('roles.name')->label('Peran')->badge()
                    ->formatStateUsing(fn (string $state): string => UserForm::ROLE_LABELS[$state] ?? $state),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('two_factor')->label('2 langkah')->boolean()
                    ->state(fn (User $record): bool => $record->hasTwoFactor())->toggleable(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('roles')->label('Peran')->relationship('roles', 'name')->preload(),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('resetTwoFactor')
                    ->label('Reset verifikasi 2 langkah')
                    ->icon(Heroicon::OutlinedShieldExclamation)
                    ->color('gray')
                    ->visible(fn (User $record): bool => $record->hasTwoFactor())
                    ->requiresConfirmation()
                    ->modalDescription('Pakai bila HP pemilik akun hilang atau ganti HP. Setelah direset, pemilik akun login dengan kata sandi saja lalu mengaktifkan ulang di Profil.')
                    ->action(function (User $record): void {
                        $record->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
                        activity()->performedOn($record)->event('updated')
                            ->withProperties(['attributes' => ['verifikasi_2_langkah' => 'Direset'], 'old' => ['verifikasi_2_langkah' => 'Aktif']])
                            ->log('Verifikasi 2 langkah direset');
                        Notification::make()->title('Verifikasi 2 langkah direset.')->success()->send();
                    }),
            ]);
    }
}
