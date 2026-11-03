<?php

namespace App\Filament\Resources\SecurityGuards;

use App\Filament\Resources\SecurityAttendances\SecurityAttendanceResource;
use App\Filament\Resources\SecurityGuards\Pages\ManageSecurityGuards;
use App\Models\SecurityAttendance;
use App\Models\SecurityGuard;
use App\Services\SecurityAttendanceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use UnitEnum;

/**
 * Data petugas security dari vendor. Terpisah dari data karyawan, cuti, dan payroll.
 */
class SecurityGuardResource extends Resource
{
    protected static ?string $model = SecurityGuard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?string $modelLabel = 'petugas security';

    protected static ?string $pluralModelLabel = 'Security Pihak Ketiga';

    protected static ?string $slug = 'security-pihak-ketiga';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(2)->columnSpanFull()->schema([
                    TextInput::make('name')->label('Nama petugas')->required()->maxLength(120),
                    TextInput::make('guard_code')->label('ID petugas dari vendor')->required()->maxLength(40)->unique(ignoreRecord: true)
                        ->regex('/^[A-Za-z0-9._-]+$/')->validationMessages(['regex' => 'Gunakan huruf, angka, titik, garis bawah, atau strip.']),
                    TextInput::make('vendor_name')->label('Perusahaan vendor')->required()->maxLength(120)
                        ->datalist(fn (): array => SecurityGuard::query()->distinct()->orderBy('vendor_name')->pluck('vendor_name')->all()),
                    TextInput::make('phone')->label('No. HP')->tel()->maxLength(30),
                    Select::make('branch_id')->label('Lokasi jaga')->relationship('branch', 'name')->preload()
                        ->helperText('Absen GPS hanya diterima di dalam radius lokasi ini.'),
                    Select::make('shift_id')->label('Shift')->relationship('shift', 'name')->preload()
                        ->helperText('Shift bawaan bila belum ada jadwal jaga. Untuk menghitung keterlambatan.'),
                    TextInput::make('machine_pin')->label('ID di mesin absensi')->maxLength(30)->unique(ignoreRecord: true)
                        ->rules([Rule::unique('employees', 'machine_pin')])
                        ->validationMessages(['unique' => 'ID mesin ini sudah dipakai karyawan atau petugas lain.'])
                        ->helperText('Isi bila petugas juga scan di mesin Magic Fiface.'),
                    Toggle::make('is_active')->label('Aktif')->default(true)->inline(false)
                        ->helperText('Nonaktifkan bila petugas berganti. Akun loginnya ikut nonaktif.'),
                    Toggle::make('is_squad_leader')->label('Danru (komandan regu)')->inline(false)
                        ->helperText('Danru boleh mengatur jadwal jaga dan barang pos petugas di lokasinya, serta menandai "Mengetahui" serah terima.'),
                ]),
                Textarea::make('notes')->label('Catatan')->maxLength(1000)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['branch', 'shift', 'user']))
            ->defaultSort('name')
            ->emptyStateHeading('Belum ada petugas security')
            ->emptyStateDescription('Tambahkan petugas dari vendor agar absensinya bisa dicatat.')
            ->columns([
                TextColumn::make('name')->label('Petugas')->searchable()->weight('medium')
                    ->description(fn (SecurityGuard $record): string => $record->guard_code.($record->is_squad_leader ? ' · Danru' : '')),
                TextColumn::make('vendor_name')->label('Vendor')->searchable()->sortable(),
                TextColumn::make('branch.name')->label('Lokasi jaga')->placeholder('Belum ditetapkan')
                    ->description(fn (SecurityGuard $record): ?string => $record->shift?->name),
                TextColumn::make('on_duty')->label('Hari ini')->badge()
                    ->state(function (SecurityGuard $record): string {
                        $open = app(SecurityAttendanceService::class)->openShift($record, now()->toImmutable());

                        return $open === null ? 'Tidak jaga' : 'Jaga sejak '.$open->check_in_at->format('H:i');
                    })
                    ->color(fn (string $state): string => str_starts_with($state, 'Jaga') ? 'success' : 'gray'),
                IconColumn::make('user_id')->label('Akun')->boolean()->state(fn (SecurityGuard $record): bool => $record->user_id !== null)
                    ->tooltip(fn (SecurityGuard $record): string => $record->user?->email ?? 'Belum ada akun login'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('vendor_name')->label('Vendor')
                    ->options(fn (): array => SecurityGuard::query()->distinct()->orderBy('vendor_name')->pluck('vendor_name', 'vendor_name')->all()),
                SelectFilter::make('branch_id')->label('Lokasi jaga')->relationship('branch', 'name'),
                TernaryFilter::make('is_active')->label('Aktif')->default(true),
            ])
            ->recordActions([
                Action::make('attendance')->label('Absensi')->icon(Heroicon::OutlinedClock)->color('gray')
                    ->url(fn (SecurityGuard $record): string => SecurityAttendanceResource::getUrl('index', ['filters' => ['security_guard_id' => ['value' => $record->id]]])),
                Action::make('createLogin')->label('Buat akun')->icon(Heroicon::OutlinedKey)->color('gray')
                    ->visible(fn (SecurityGuard $record): bool => $record->user_id === null && auth()->user()->isHrd())
                    ->modalHeading('Akun login petugas')
                    ->modalDescription('Petugas masuk lewat browser HP untuk absen GPS di lokasi jaga. Sampaikan kata sandi awal langsung ke petugas, jangan lewat grup chat.')
                    ->schema([
                        TextInput::make('email')->label('Email login')->email()->required()->unique('users', 'email'),
                        TextInput::make('password')->label('Kata sandi awal')->password()->revealable()->required()->minLength(8),
                    ])
                    ->action(function (SecurityGuard $record, array $data, SecurityAttendanceService $service): void {
                        $service->createLogin($record, $data['email'], $data['password'], auth()->user());
                        Notification::make()->title('Akun petugas dibuat')->success()->send();
                    }),
                EditAction::make()->label('Ubah'),
                DeleteAction::make()->label('Hapus')
                    ->visible(fn (SecurityGuard $record): bool => ! SecurityAttendance::query()->where('security_guard_id', $record->id)->exists())
                    ->modalDescription('Petugas yang sudah punya absensi tidak bisa dihapus, cukup dinonaktifkan.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSecurityGuards::route('/'),
        ];
    }
}
