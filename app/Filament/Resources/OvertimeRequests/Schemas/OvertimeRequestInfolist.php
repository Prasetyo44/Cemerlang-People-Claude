<?php

namespace App\Filament\Resources\OvertimeRequests\Schemas;

use App\Models\OvertimeParticipant;
use App\Models\OvertimeRequest;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OvertimeRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Surat Perintah Lembur')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('code')->label('Nomor'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('requester.name')->label('Diajukan oleh')
                            ->formatStateUsing(fn (OvertimeRequest $record): string => "{$record->requester->name} · {$record->department?->name}"),
                        TextEntry::make('overtime_type')->label('Jenis lembur')
                            ->state(fn (OvertimeRequest $record): string => ($type = $record->effectiveType()) ? "{$type->name} · {$type->summary()}" : 'Lembur Biasa'),
                        TextEntry::make('timing')->label('Waktu lembur'),
                        TextEntry::make('work_date')->label('Waktu')
                            ->formatStateUsing(fn (OvertimeRequest $record): string => $record->work_date->translatedFormat('l, d M Y').' · '.$record->start_at->format('H:i').' - '.$record->end_at->format('H:i').($record->end_at->isSameDay($record->start_at) ? '' : ' (+1 hari)')),
                        TextEntry::make('break_minutes')->label('Istirahat')->suffix(' menit'),
                        TextEntry::make('location')->label('Lokasi'),
                        TextEntry::make('work_description')->label('Pekerjaan')->columnSpanFull(),
                    ]),
                Section::make('Alur persetujuan')
                    ->columnSpan(1)
                    ->schema([
                        RepeatableEntry::make('approvalSteps')->hiddenLabel()
                            ->schema([
                                TextEntry::make('label')->hiddenLabel()->weight('bold')
                                    ->formatStateUsing(fn ($record): string => "{$record->sort_order}. {$record->label}"),
                                TextEntry::make('approver')->hiddenLabel()->state(fn ($record): string => $record->describeApprover()),
                                TextEntry::make('status')->hiddenLabel()->badge(),
                                TextEntry::make('acted_at')->hiddenLabel()
                                    ->formatStateUsing(fn ($record): string => $record->acted_at->translatedFormat('d M Y H:i').' oleh '.$record->actedBy?->name)
                                    ->visible(fn ($record): bool => $record->acted_at !== null),
                                TextEntry::make('note')->hiddenLabel()->visible(fn ($record): bool => filled($record->note))->color('gray'),
                            ]),
                    ]),
                Section::make('Peserta & hasil hitung dari absensi')
                    ->description('Dihitung otomatis setiap absensi berubah. Sisa 30 menit atau lebih dibulatkan ke atas menjadi 1 jam.')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('participants')->hiddenLabel()
                            ->columns(6)
                            ->schema([
                                TextEntry::make('employee.name')->label('Karyawan')
                                    ->formatStateUsing(fn (OvertimeParticipant $record): string => "{$record->employee->name} ({$record->employee->nik})")
                                    ->helperText(fn (OvertimeParticipant $record): ?string => $record->addition_status === null ? null
                                        : $record->addition_status->getLabel().' · '.$record->addition_reason.($record->addition_note ? ' · '.$record->addition_note : '')),
                                TextEntry::make('actual_minutes')->label('Menit sah')
                                    ->formatStateUsing(fn (OvertimeParticipant $record): string => $record->actual_minutes > 0 ? "{$record->actual_minutes} menit" : ($record->calculation_note ?? '-')),
                                TextEntry::make('paid_hours')->label('Jam dibayar')
                                    ->formatStateUsing(fn (OvertimeParticipant $record): string => "{$record->paid_hours} jam × {$record->multiplier}"),
                                TextEntry::make('meal_allowance')->label('Uang makan')->money('IDR', locale: 'id', decimalPlaces: 0),
                                TextEntry::make('quantity')->label('Jumlah hasil (borongan)')->placeholder('-')
                                    ->visible(fn (OvertimeParticipant $record): bool => $record->quantity !== null),
                                TextEntry::make('result')->label('Hasil')->badge()->placeholder('Belum diisi'),
                                TextEntry::make('result_note')->label('Keterangan')->placeholder('-')
                                    ->formatStateUsing(fn (OvertimeParticipant $record): string => collect([$record->result_note, $record->follow_up ? 'Tindak lanjut: '.$record->follow_up : null])->filter()->implode(' · ')),
                            ]),
                    ]),
            ]);
    }
}
