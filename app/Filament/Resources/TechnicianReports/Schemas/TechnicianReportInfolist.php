<?php

namespace App\Filament\Resources\TechnicianReports\Schemas;

use App\Enums\TechnicianReportForm;
use App\Models\Attachment;
use App\Models\TechnicianReport;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class TechnicianReportInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $isPaint = fn (TechnicianReport $record): bool => $record->form === TechnicianReportForm::Paint;
        $isInk = fn (TechnicianReport $record): bool => $record->form === TechnicianReportForm::Ink;
        $multiline = fn (?string $state): HtmlString => new HtmlString(nl2br(e((string) $state)));
        $detail = fn (string $key, string $label): TextEntry => TextEntry::make("details.{$key}")->label($label)->placeholder('-');

        return $schema
            ->columns(3)
            ->components([
                Section::make('Kunjungan')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('form')->label('Formulir')->badge(),
                        TextEntry::make('purposes')->label('Tujuan')->state(fn (TechnicianReport $record): string => $record->purposesLabel()),
                        TextEntry::make('visit_date')->label('Hari/tanggal')->date('l, d M Y'),
                        TextEntry::make('employee.name')->label('Teknisi')
                            ->formatStateUsing(fn (TechnicianReport $record): string => "{$record->employee->name} ({$record->employee->nik})"),
                        TextEntry::make('customer_name')->label('Customer'),
                        TextEntry::make('contact_person')->label('Contact person')->placeholder('-'),
                        TextEntry::make('address')->label('Alamat')->placeholder('-')->visible($isPaint),
                        TextEntry::make('phone')->label('No. telp.')->placeholder('-')->visible($isPaint),
                        TextEntry::make('sales_name')->label(fn (TechnicianReport $record): string => $record->form === TechnicianReportForm::Paint ? 'Sales/TA' : 'Technical/Sales')->placeholder('-'),
                        TextEntry::make('topic')->label('Topik')->placeholder('-'),
                        TextEntry::make('report')->label('Report')->columnSpanFull()->formatStateUsing($multiline),
                        TextEntry::make('conclusion')->label('Kesimpulan')->placeholder('-')->columnSpanFull()->visible($isPaint)
                            ->formatStateUsing($multiline),
                    ]),
                Section::make('Data teknis')
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        $detail('sj_no', 'No SJ')->visible($isPaint),
                        $detail('sps_no', 'No SPS')->visible($isPaint),
                        ...collect(TechnicianReportForm::PAINT_MEASUREMENTS)->map(fn (string $label, string $key): TextEntry => $detail($key, $label)->visible($isPaint))->values()->all(),
                        ...collect(TechnicianReportForm::INK_TRIAL_FIELDS + TechnicianReportForm::INK_LOT_FIELDS)->map(fn (string $label, string $key): TextEntry => $detail($key, $label)->visible($isInk))->values()->all(),
                    ]),
                Section::make('Unit printing')
                    ->columnSpanFull()
                    ->visible($isInk)
                    ->schema([
                        View::make('filament.technician-reports.ink-units'),
                    ]),
                Section::make('Tanda tangan & foto')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('customer_signer_name')->label('Nama customer yang tanda tangan')->placeholder('-'),
                        ImageEntry::make('customer_signature')->label('Tanda tangan customer')->imageHeight(80)
                            ->state(fn (TechnicianReport $record): ?string => $record->customerSignatureDataUri())
                            ->placeholder('Belum ada (bisa ditandatangani di HP teknisi)'),
                        ImageEntry::make('photos')->label('Foto pendukung')->imageHeight(140)->columnSpan(2)
                            ->state(fn (TechnicianReport $record): array => $record->attachments->map(fn (Attachment $photo): string => route('attachments.show', $photo))->all())
                            ->placeholder('Tidak ada foto'),
                    ]),
            ]);
    }
}
