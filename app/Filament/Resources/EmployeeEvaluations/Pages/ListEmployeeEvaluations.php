<?php

namespace App\Filament\Resources\EmployeeEvaluations\Pages;

use App\Filament\Resources\EmployeeEvaluations\EmployeeEvaluationResource;
use App\Models\Setting;
use Filament\Resources\Pages\ListRecords;

class ListEmployeeEvaluations extends ListRecords
{
    protected static string $resource = EmployeeEvaluationResource::class;

    public function getSubheading(): ?string
    {
        return 'Evaluasi dibuat otomatis '.(int) Setting::get('evaluation.lead_days').' hari sebelum masa percobaan atau kontrak berakhir. Atasan langsung menilai, Direksi memutuskan.';
    }

    protected function getHeaderActions(): array
    {
        return [
            EmployeeEvaluationResource::openAction(),
        ];
    }
}
