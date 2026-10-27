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
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
                TextInput::make('ip_address')->label('IP mesin di LAN')->placeholder('192.168.2.6')->ipv4()->required(),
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
                Action::make('downloadConfig')
                    ->label('Unduh config.json')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->requiresConfirmation()
                    ->modalHeading('Unduh config.json dengan kunci baru?')
                    ->modalDescription('Setiap unduhan membuat kunci baru dan kunci lama langsung tidak berlaku. Pasang ulang penghubung di komputer kantor memakai file ini. Simpan sebagai rahasia perusahaan.')
                    ->modalSubmitActionLabel('Unduh')
                    ->action(fn (AttendanceMachine $record): StreamedResponse => response()->streamDownload(
                        fn () => print (json_encode(self::bridgeConfig($record, $record->rotateApiKey()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)),
                        'config.json',
                        ['Content-Type' => 'application/json'],
                    )),
            ]);
    }

    /**
     * Isi config.json untuk program penghubung di komputer kantor (folder machine-bridge).
     *
     * @return array{api_url: string, api_token: string, device_ip: string|null, device_port: int, device_password: int, transport: string, expected_serial: string, start_date: string, interval_seconds: int}
     */
    public static function bridgeConfig(AttendanceMachine $machine, string $apiKey): array
    {
        return [
            'api_url' => route('api.v1.machine.logs'),
            'api_token' => $apiKey,
            'device_ip' => $machine->ip_address,
            'device_port' => 4370,
            'device_password' => 0,
            'transport' => 'tcp',
            'expected_serial' => $machine->serial_number,
            'start_date' => today()->toDateString(),
            'interval_seconds' => 180,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAttendanceMachines::route('/'),
        ];
    }
}
