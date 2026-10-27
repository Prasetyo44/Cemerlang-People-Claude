<?php

namespace App\Filament\Resources\ApprovalRules\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ApprovalRuleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Berlaku untuk')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('Nama aturan'),
                        TextEntry::make('request_kind')->label('Jenis pengajuan')->badge(),
                        TextEntry::make('department.name')->label('Departemen')->placeholder('Semua departemen'),
                        TextEntry::make('min_position_level')->label('Jenjang dari')->placeholder('Paling rendah'),
                        TextEntry::make('max_position_level')->label('Sampai jenjang')->placeholder('Paling tinggi'),
                        IconEntry::make('is_active')->label('Aktif')->boolean(),
                    ]),
                Section::make('Tahap persetujuan')
                    ->schema([
                        RepeatableEntry::make('steps')
                            ->hiddenLabel()
                            ->placeholder('Tidak ada tahap: pengajuan langsung disetujui.')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('label')->label('Tahap'),
                                TextEntry::make('approver_type')->label('Penyetuju'),
                                TextEntry::make('position_level')->label('Jenjang')->placeholder('-'),
                                TextEntry::make('detail')->label('Peran / karyawan')->placeholder('-')
                                    ->state(fn ($record): ?string => $record->employee?->name ?? $record->role_name),
                            ]),
                    ]),
            ]);
    }
}
