<?php

namespace App\Filament\Resources\EmployeeRequests\Schemas;

use App\Models\Attachment;
use App\Models\EmployeeRequest;
use App\Services\DailyWorkerPay;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EmployeeRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Detail pengajuan')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('code')->label('Nomor'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('employee.name')->label('Karyawan')
                            ->formatStateUsing(fn (EmployeeRequest $record): string => "{$record->employee->name} ({$record->employee->nik})"),
                        TextEntry::make('kind')->label('Jenis')
                            ->formatStateUsing(fn (EmployeeRequest $record): string => $record->kind->getLabel().($record->leaveType ? ' · '.$record->leaveType->name : '')),
                        TextEntry::make('start_date')->label('Tanggal')
                            ->formatStateUsing(fn (EmployeeRequest $record): string => $record->start_date->translatedFormat('d M Y').($record->end_date->equalTo($record->start_date) ? '' : ' s/d '.$record->end_date->translatedFormat('d M Y'))),
                        TextEntry::make('daily_worker_paid')->label('Upah Harian Lepas')
                            ->visible(fn (EmployeeRequest $record): bool => app(DailyWorkerPay::class)->needsDecision($record) || $record->daily_worker_paid !== null)
                            ->state(fn (EmployeeRequest $record): string => match ($record->daily_worker_paid) {
                                true => 'Dihitung masuk dan dibayar (keputusan HRD)',
                                false => 'Tidak dibayar (keputusan HRD)',
                                null => 'Menunggu keputusan HRD',
                            }.($record->daily_worker_pay_note ? ' · '.$record->daily_worker_pay_note : ''))
                            ->badge()
                            ->color(fn (EmployeeRequest $record): string => match ($record->daily_worker_paid) {
                                true => 'success',
                                false => 'gray',
                                null => 'warning',
                            }),
                        TextEntry::make('days')->label('Jumlah hari kerja')->visible(fn (EmployeeRequest $record): bool => $record->days > 0),
                        TextEntry::make('attendanceCorrection.check_in_at')->label('Jam masuk yang diajukan')->dateTime('d M Y H:i')->placeholder('-')
                            ->visible(fn (EmployeeRequest $record): bool => $record->attendanceCorrection !== null),
                        TextEntry::make('attendanceCorrection.check_out_at')->label('Jam pulang yang diajukan')->dateTime('d M Y H:i')->placeholder('-')
                            ->visible(fn (EmployeeRequest $record): bool => $record->attendanceCorrection !== null),
                        TextEntry::make('reason')->label('Alasan')->columnSpanFull(),
                        TextEntry::make('attachments')->label('Lampiran')->columnSpanFull()
                            ->state(fn (EmployeeRequest $record): array => $record->attachments
                                ->map(fn (Attachment $attachment): string => '<a class="underline" target="_blank" href="'.e(route('attachments.show', $attachment)).'">'.e($attachment->original_name).'</a>')
                                ->all())
                            ->html()
                            ->listWithLineBreaks()
                            ->placeholder('Tidak ada'),
                    ]),
                Section::make('Alur persetujuan')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('no_steps')->hiddenLabel()->state('Tidak memerlukan persetujuan.')
                            ->visible(fn (EmployeeRequest $record): bool => $record->approvalSteps->isEmpty()),
                        RepeatableEntry::make('approvalSteps')->hiddenLabel()
                            ->schema([
                                TextEntry::make('label')->hiddenLabel()->weight('bold')
                                    ->formatStateUsing(fn ($record): string => "{$record->sort_order}. {$record->label}"),
                                TextEntry::make('approver')->hiddenLabel()->state(fn ($record): string => $record->describeApprover()),
                                TextEntry::make('status')->hiddenLabel()->badge(),
                                TextEntry::make('acted_at')->hiddenLabel()->dateTime('d M Y H:i')
                                    ->formatStateUsing(fn ($record): string => $record->acted_at->translatedFormat('d M Y H:i').' oleh '.$record->actedBy?->name)
                                    ->visible(fn ($record): bool => $record->acted_at !== null),
                                TextEntry::make('note')->hiddenLabel()->visible(fn ($record): bool => filled($record->note))->color('gray'),
                            ]),
                    ]),
            ]);
    }
}
