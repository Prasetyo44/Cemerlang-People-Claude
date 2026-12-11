<?php

namespace App\Filament\Resources\PpeIssuances\Pages;

use App\Filament\Resources\PpeIssuances\PpeIssuanceResource;
use Filament\Resources\Pages\ListRecords;

class ListPpeIssuances extends ListRecords
{
    protected static string $resource = PpeIssuanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PpeIssuanceResource::issueAction(),
        ];
    }
}
