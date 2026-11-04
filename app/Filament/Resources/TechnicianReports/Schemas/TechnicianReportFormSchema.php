<?php

namespace App\Filament\Resources\TechnicianReports\Schemas;

use App\Enums\TechnicianReportForm;
use App\Models\Attachment;
use App\Models\TechnicianReport;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Isian laporan teknisi di website, sama dengan isian di aplikasi Android. Bagian yang tampil mengikuti formulir yang dipilih.
 */
class TechnicianReportFormSchema
{
    /**
     * @return array<int, mixed>
     */
    public static function components(?TechnicianReport $record = null): array
    {
        $formOf = fn (Get $get): TechnicianReportForm => ($state = $get('form')) instanceof TechnicianReportForm ? $state : (TechnicianReportForm::tryFrom((string) $state) ?? TechnicianReportForm::Paint);
        $isPaint = fn (Get $get): bool => $formOf($get) === TechnicianReportForm::Paint;
        $isInk = fn (Get $get): bool => $formOf($get) === TechnicianReportForm::Ink;
        $text = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->maxLength(100);

        return [
            Section::make('Kunjungan')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->columnSpan(fn (Get $get): int|string => $isPaint($get) ? 2 : 'full')
                ->columns(2)
                ->schema([
                    Select::make('form')->label('Formulir')->options(TechnicianReportForm::class)->required()->live()
                        ->selectablePlaceholder(false)
                        ->afterStateUpdated(fn (callable $set) => $set('purposes', [])),
                    DatePicker::make('visit_date')->label('Hari/tanggal kunjungan')->native(false)->displayFormat('l, d M Y')
                        ->maxDate(today())->default(today())->required(),
                    TextInput::make('customer_name')->label('Customer')->required()->minLength(2)->maxLength(150),
                    TextInput::make('contact_person')->label('Contact person')->maxLength(150),
                    TextInput::make('address')->label('Alamat')->maxLength(500)->visible($isPaint),
                    TextInput::make('phone')->label('No. telp.')->tel()->maxLength(50)->visible($isPaint),
                    TextInput::make('sales_name')->label(fn (Get $get): string => $isPaint($get) ? 'Sales/TA' : 'Technical/Sales')->maxLength(150),
                    TextInput::make('topic')->label('Topik')->maxLength(500),
                    CheckboxList::make('purposes')->label('Tujuan kunjungan')->required()->columns(3)->columnSpanFull()
                        ->options(fn (Get $get): array => collect($formOf($get)->purposes())
                            ->mapWithKeys(fn ($purpose): array => [$purpose->value => $formOf($get)->purposeLabel($purpose)])
                            ->all()),
                ]),
            Section::make('Data cat')
                ->icon(Heroicon::OutlinedBeaker)
                ->columnSpan(1)
                ->columns(2)
                ->visible($isPaint)
                ->schema([
                    $text('details.sj_no', 'No SJ'),
                    $text('details.sps_no', 'No SPS'),
                    ...collect(TechnicianReportForm::PAINT_MEASUREMENTS)->map(fn (string $label, string $key): TextInput => $text("details.{$key}", $label))->values()->all(),
                ]),
            Section::make('Trial')
                ->icon(Heroicon::OutlinedBeaker)
                ->columnSpanFull()
                ->visible($isInk)
                ->schema([
                    Grid::make(4)->schema(collect(TechnicianReportForm::INK_TRIAL_FIELDS)->map(fn (string $label, string $key): TextInput => $text("details.{$key}", $label))->values()->all()),
                    Repeater::make('details.units')->label('Unit printing (maksimal '.TechnicianReportForm::INK_UNIT_ROWS.' baris)')
                        ->maxItems(TechnicianReportForm::INK_UNIT_ROWS)->defaultItems(0)->addActionLabel('Tambah unit')->reorderable(false)
                        ->table(collect(TechnicianReportForm::INK_UNIT_COLUMNS)->map(fn (string $label): TableColumn => TableColumn::make($label))->values()->all())
                        ->schema(collect(TechnicianReportForm::INK_UNIT_COLUMNS)->map(fn (string $label, string $key): TextInput => TextInput::make($key)->maxLength(60))->values()->all()),
                    Grid::make(3)->schema(collect(TechnicianReportForm::INK_LOT_FIELDS)->map(fn (string $label, string $key): TextInput => $text("details.{$key}", $label))->values()->all()),
                ]),
            Section::make('Laporan')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->columnSpanFull()
                ->schema([
                    Textarea::make('report')->label('Report')->required()->minLength(3)->maxLength(5000)->rows(8),
                    Textarea::make('conclusion')->label('Kesimpulan')->maxLength(3000)->rows(4)->visible($isPaint),
                ]),
            Section::make('Customer & foto')
                ->icon(Heroicon::OutlinedPaperClip)
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    TextInput::make('customer_signer_name')->label('Nama customer yang tanda tangan')->maxLength(150)
                        ->helperText('Tanda tangan customer bisa langsung dibuat di HP teknisi. Bila kosong, kolom tanda tangan di cetakan dibiarkan kosong.'),
                    Toggle::make('remove_customer_signature')->label('Hapus tanda tangan customer yang tersimpan')->inline(false)
                        ->visible($record?->customer_signature_path !== null),
                    CheckboxList::make('remove_photo_ids')->label('Hapus foto yang tersimpan')
                        ->options($record?->attachments->mapWithKeys(fn (Attachment $photo): array => [$photo->id => $photo->original_name])->all() ?? [])
                        ->visible($record !== null && $record->attachments->isNotEmpty()),
                    FileUpload::make('photos')->label('Tambah foto pendukung (opsional)')
                        ->multiple()->maxFiles(TechnicianReport::MAX_PHOTOS)->maxSize(2048)->acceptedFileTypes(['image/jpeg'])->storeFiles(false)
                        ->helperText('Foto hasil trial atau kondisi lapangan, JPG maksimal 2 MB. Total paling banyak '.TechnicianReport::MAX_PHOTOS.' foto.'),
                ]),
        ];
    }
}
