<?php

namespace App\Filament\Resources\AttendanceMachines;

use App\Filament\Resources\AttendanceMachines\Pages\ManageAttendanceMachines;
use App\Models\AttendanceMachine;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AttendanceMachineResource extends Resource
{
    protected static ?string $model = AttendanceMachine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $modelLabel = 'mesin absensi';

    protected static ?string $pluralModelLabel = 'Mesin Absensi';

    protected static ?string $slug = 'mesin-absensi';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('branch_id')->label('Cabang')->relationship('branch', 'name')->required(),
                TextInput::make('name')->label('Nama mesin')->default('Magic Fiface')->required(),
                TextInput::make('serial_number')->label('Nomor seri')->required()->unique(ignoreRecord: true)
                    ->helperText('Cocokkan dengan nomor seri di mesin. Program penghubung menolak kiriman jika berbeda.'),
                TextInput::make('ip_address')->label('IP mesin di LAN')->placeholder('192.168.2.6'),
                Toggle::make('is_active')->label('Aktif')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Mesin'),
                TextColumn::make('branch.name')->label('Cabang'),
                TextColumn::make('serial_number')->label('Nomor seri')->copyable(),
                TextColumn::make('ip_address')->label('IP'),
                TextColumn::make('last_seen_at')->label('Kiriman terakhir')->since()->placeholder('Belum pernah')
                    ->color(fn (AttendanceMachine $record): string => $record->last_seen_at?->gt(now()->subMinutes(15)) ? 'success' : 'danger'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('rotateKey')
                    ->label('Buat kunci baru')
                    ->icon(Heroicon::OutlinedKey)
                    ->requiresConfirmation()
                    ->modalDescription('Kunci lama langsung tidak berlaku. Program penghubung di komputer kantor harus diisi kunci baru.')
                    ->action(function (AttendanceMachine $record): void {
                        Notification::make()
                            ->title('Kunci baru untuk '.$record->name)
                            ->body('Salin sekarang, kunci hanya ditampilkan sekali: '.$record->rotateApiKey())
                            ->persistent()
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAttendanceMachines::route('/'),
        ];
    }
}
