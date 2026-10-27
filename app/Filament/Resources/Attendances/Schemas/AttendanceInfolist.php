<?php

namespace App\Filament\Resources\Attendances\Schemas;

use App\Models\Attendance;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AttendanceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->schema([
                        TextEntry::make('employee.name')->label('Karyawan'),
                        TextEntry::make('work_date')->label('Tanggal kerja')->date('l, d M Y'),
                        TextEntry::make('shift.name')->label('Shift')->placeholder('-'),
                        TextEntry::make('check_in_at')->label('Masuk')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('check_out_at')->label('Pulang')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('check_in_source')->label('Sumber masuk')->placeholder('-'),
                        TextEntry::make('check_out_source')->label('Sumber pulang')->placeholder('-'),
                        TextEntry::make('late_minutes')->label('Terlambat')->suffix(' menit'),
                        TextEntry::make('check_in_map')->label('Lokasi masuk')
                            ->state(fn (Attendance $record): ?string => $record->check_in_latitude !== null ? "{$record->check_in_latitude}, {$record->check_in_longitude}" : null)
                            ->url(fn (Attendance $record): ?string => $record->check_in_latitude !== null ? "https://www.google.com/maps?q={$record->check_in_latitude},{$record->check_in_longitude}" : null, shouldOpenInNewTab: true)
                            ->placeholder('-'),
                        TextEntry::make('check_out_map')->label('Lokasi pulang')
                            ->state(fn (Attendance $record): ?string => $record->check_out_latitude !== null ? "{$record->check_out_latitude}, {$record->check_out_longitude}" : null)
                            ->url(fn (Attendance $record): ?string => $record->check_out_latitude !== null ? "https://www.google.com/maps?q={$record->check_out_latitude},{$record->check_out_longitude}" : null, shouldOpenInNewTab: true)
                            ->placeholder('-'),
                        IconEntry::make('is_locked')->label('Dikunci HRD')->boolean(),
                        TextEntry::make('note')->label('Catatan')->placeholder('-')->columnSpanFull(),
                    ]),
            ]);
    }
}
