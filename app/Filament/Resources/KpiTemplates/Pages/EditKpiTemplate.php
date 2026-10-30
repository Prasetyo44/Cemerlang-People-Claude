<?php

namespace App\Filament\Resources\KpiTemplates\Pages;

use App\Filament\Resources\KpiTemplates\KpiTemplateResource;
use Filament\Resources\Pages\EditRecord;

class EditKpiTemplate extends EditRecord
{
    protected static string $resource = KpiTemplateResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
