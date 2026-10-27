<?php

namespace App\Filament\Resources\CustomerVisits\Schemas;

use App\Enums\VisitCategory;
use App\Models\CustomerVisit;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CustomerVisitInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Kunjungan')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('employee.name')->label('Karyawan')
                            ->formatStateUsing(fn (CustomerVisit $record): string => "{$record->employee->name} ({$record->employee->nik}) · {$record->employee->department?->name}"),
                        TextEntry::make('created_at')->label('Diterima')->dateTime('d M Y H:i'),
                        TextEntry::make('category')->label('Kelompok')->badge(),
                        TextEntry::make('activities')->label('Kegiatan')
                            ->state(fn (CustomerVisit $record): string => $record->activitiesLabel())
                            ->visible(fn (CustomerVisit $record): bool => $record->category === VisitCategory::SalesRetail),
                        TextEntry::make('customer_name')->label('Toko / customer'),
                        TextEntry::make('contact_person')->label('Kontak')->placeholder('-'),
                        TextEntry::make('address')->label('Alamat')->columnSpanFull(),
                        TextEntry::make('store_code')->label('Kode toko')->placeholder('-'),
                        TextEntry::make('reference_no')->label('No. invoice / order')->placeholder('-'),
                        TextEntry::make('outcome')->label('Hasil')->badge(),
                        TextEntry::make('follow_up_on')->label('Tanggal tindak lanjut')->date('d M Y')->placeholder('-'),
                        TextEntry::make('notes')->label('Catatan hasil kunjungan')->columnSpanFull(),
                        TextEntry::make('next_action')->label('Tindak lanjut')->placeholder('-')->columnSpanFull(),
                    ]),
                Section::make('Foto & lokasi')
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('photo')->hiddenLabel()->imageHeight(260)
                            ->state(fn (CustomerVisit $record): ?string => $record->photo ? route('attachments.show', $record->photo) : null),
                        TextEntry::make('captured_at')->label('Foto diambil')->dateTime('d M Y H:i:s'),
                        TextEntry::make('latitude')->label('GPS')
                            ->formatStateUsing(fn (CustomerVisit $record): string => "{$record->latitude}, {$record->longitude} (akurasi {$record->accuracy_m} m)")
                            ->url(fn (CustomerVisit $record): string => $record->mapUrl(), shouldOpenInNewTab: true)
                            ->color('primary'),
                    ]),
            ]);
    }
}
