<?php

namespace App\Filament\Resources\Attendances\Schemas;

use App\Enums\AttendanceStatus;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Koreksi langsung oleh HRD. Hasilnya dikunci sehingga tidak ditimpa scan mesin berikutnya.
 */
class AttendanceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Koreksi absensi oleh HRD')
                    ->description('Perubahan di sini dikunci dan tercatat di log audit. Untuk karyawan, gunakan pengajuan Koreksi Absensi.')
                    ->columns(2)
                    ->schema([
                        DateTimePicker::make('check_in_at')->label('Jam masuk')->seconds(false),
                        DateTimePicker::make('check_out_at')->label('Jam pulang')->seconds(false)->after('check_in_at'),
                        Select::make('status')->label('Status')->options(AttendanceStatus::class)->required(),
                        TextInput::make('late_minutes')->label('Terlambat (menit)')->numeric()->minValue(0)->required(),
                        Textarea::make('note')->label('Alasan koreksi')->required()->columnSpanFull(),
                    ]),
            ]);
    }
}
