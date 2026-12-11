<?php

namespace App\Filament\Resources\Reimbursements\Schemas;

use App\Models\Attachment;
use App\Models\Reimbursement;
use App\Models\ReimbursementItem;
use App\Services\ReimbursementService;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReimbursementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Reimbursement')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('code')->label('Nomor'),
                        TextEntry::make('created_at')->label('Tanggal pengajuan')->date('d M Y'),
                        TextEntry::make('employee.name')->label('Pemohon')
                            ->formatStateUsing(fn (Reimbursement $record): string => "{$record->employee->name} ({$record->employee->nik}) · {$record->employee->department?->name}"),
                        TextEntry::make('total_amount')->label('Total')->money('IDR', locale: 'id', decimalPlaces: 0)->weight('bold'),
                        TextEntry::make('annual_limit')->label('Plafon tahun ini')
                            ->state(function (Reimbursement $record): ?string {
                                $summary = ReimbursementService::limitSummary($record->employee);
                                $rupiah = fn (int $value): string => 'Rp '.number_format($value, 0, ',', '.');

                                return $summary['limit'] === null ? null : $rupiah($summary['limit']).' · terpakai '.$rupiah($summary['used']).' · sisa '.$rupiah($summary['remaining']);
                            })
                            ->helperText('Terpakai termasuk pengajuan ini dan yang masih menunggu.')
                            ->visible(fn (Reimbursement $record): bool => ReimbursementService::annualLimit($record->employee) !== null)
                            ->columnSpanFull(),
                        TextEntry::make('purpose')->label('Kebutuhan')->columnSpanFull(),
                        TextEntry::make('status')->label('Persetujuan')->badge(),
                        TextEntry::make('payment_status')->label('Pencairan')->badge()->placeholder('Menunggu persetujuan'),
                        TextEntry::make('paid_on')->label('Dibayar')
                            ->formatStateUsing(fn (Reimbursement $record): string => $record->paid_on->translatedFormat('d M Y').' · '.ucfirst((string) $record->payment_method).' · '.$record->payment_reference.' · oleh '.$record->paidBy?->name)
                            ->visible(fn (Reimbursement $record): bool => $record->paid_on !== null)
                            ->columnSpanFull(),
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
                Section::make('Nota')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('items')->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('expense_date')->label('Tanggal nota')->date('d M Y'),
                                TextEntry::make('description')->label('Keterangan'),
                                TextEntry::make('amount')->label('Nominal')->money('IDR', locale: 'id', decimalPlaces: 0),
                                TextEntry::make('attachments')->label('Bukti')
                                    ->state(fn (ReimbursementItem $record): array => $record->attachments
                                        ->map(fn (Attachment $attachment): string => '<a class="underline" target="_blank" href="'.e(route('attachments.show', $attachment)).'">'.e($attachment->original_name).'</a>')
                                        ->all())
                                    ->html()
                                    ->listWithLineBreaks(),
                            ]),
                    ]),
            ]);
    }
}
