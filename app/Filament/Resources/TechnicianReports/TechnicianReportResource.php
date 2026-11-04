<?php

namespace App\Filament\Resources\TechnicianReports;

use App\Enums\TechnicianReportForm;
use App\Filament\Resources\TechnicianReports\Pages\CreateTechnicianReport;
use App\Filament\Resources\TechnicianReports\Pages\EditTechnicianReport;
use App\Filament\Resources\TechnicianReports\Pages\ListTechnicianReports;
use App\Filament\Resources\TechnicianReports\Pages\ViewTechnicianReport;
use App\Filament\Resources\TechnicianReports\Schemas\TechnicianReportInfolist;
use App\Filament\Resources\TechnicianReports\Tables\TechnicianReportsTable;
use App\Models\Setting;
use App\Models\TechnicianReport;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TechnicianReportResource extends Resource
{
    protected static ?string $model = TechnicianReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Lapangan';

    protected static ?string $modelLabel = 'laporan teknisi';

    protected static ?string $pluralModelLabel = 'Laporan Kunjungan Teknisi';

    protected static ?string $navigationLabel = 'Laporan Teknisi';

    protected static ?string $slug = 'laporan-teknisi';

    protected static ?int $navigationSort = 11;

    protected static ?string $recordTitleAttribute = 'customer_name';

    public static function infolist(Schema $schema): Schema
    {
        return TechnicianReportInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TechnicianReportsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTechnicianReports::route('/'),
            'create' => CreateTechnicianReport::route('/buat'),
            'view' => ViewTechnicianReport::route('/{record}'),
            'edit' => EditTechnicianReport::route('/{record}/ubah'),
        ];
    }

    /**
     * HRD dan Direksi melihat semua laporan. Lainnya melihat milik sendiri dan bawahan berjenjang (Kabag Teknisi melihat timnya).
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var User|null $user */
        $user = auth()->user();
        $query = parent::getEloquentQuery()->with(['employee.department']);

        if ($user?->isHrd() || $user?->hasRole(User::ROLE_DIRECTOR)) {
            return $query;
        }

        return $query->whereIn('employee_id', $user?->visibleEmployeeIds() ?? []);
    }

    public static function printAction(): Action
    {
        return Action::make('print')
            ->label('Cetak / PDF')
            ->icon(Heroicon::OutlinedPrinter)
            ->url(fn (TechnicianReport $record): string => route('technician-reports.print', $record), shouldOpenInNewTab: true);
    }

    /**
     * Nomor dokumen, revisi, dan tanggal terbit formulir. Diubah bila Quality/Teknis merevisi formulir kertas.
     */
    public static function documentHeaderAction(): Action
    {
        return Action::make('documentHeader')
            ->label('Kepala formulir')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->visible(fn (): bool => auth()->user()->isHrd())
            ->modalDescription('Nomor dokumen, revisi, dan tanggal terbit yang tercetak di pojok kanan atas formulir.')
            ->fillForm(fn (): array => collect(TechnicianReportForm::cases())
                ->mapWithKeys(fn (TechnicianReportForm $form): array => [$form->value => $form->documentInfo()])
                ->all())
            ->schema(collect(TechnicianReportForm::cases())->map(fn (TechnicianReportForm $form): Fieldset => Fieldset::make($form->getLabel().' · '.$form->title())
                ->columns(3)
                ->schema([
                    TextInput::make("{$form->value}.document_no")->label('No. Dokumen')->required()->maxLength(40),
                    TextInput::make("{$form->value}.revision")->label('Revisi')->required()->maxLength(10),
                    TextInput::make("{$form->value}.issued_on")->label('Tgl. Terbit')->required()->maxLength(20)->placeholder('dd-mm-yyyy'),
                ]))->all())
            ->action(function (array $data): void {
                foreach (TechnicianReportForm::cases() as $form) {
                    Setting::put($form->settingKey(), [
                        'document_no' => trim((string) ($data[$form->value]['document_no'] ?? '')),
                        'revision' => trim((string) ($data[$form->value]['revision'] ?? '')),
                        'issued_on' => trim((string) ($data[$form->value]['issued_on'] ?? '')),
                    ]);
                }

                Notification::make()->title('Kepala formulir disimpan')->success()->send();
            });
    }
}
