<?php

namespace App\Filament\Resources\TechnicianReports\Pages;

use App\Filament\Resources\TechnicianReports\TechnicianReportResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTechnicianReports extends ListRecords
{
    protected static string $resource = TechnicianReportResource::class;

    protected ?string $subheading = 'Laporan kunjungan teknisi cat (FR-CAT-TS-01) dan tinta (FR-INK-TS-03). Diisi dari HP atau website, dicetak sama seperti formulir kertas.';

    protected function getHeaderActions(): array
    {
        return [
            TechnicianReportResource::documentHeaderAction(),
            CreateAction::make()->label('Isi laporan'),
        ];
    }
}
