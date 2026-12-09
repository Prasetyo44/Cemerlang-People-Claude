<?php

namespace App\Filament\Resources\Review360Cycles\Pages;

use App\Filament\Resources\Review360Cycles\Review360CycleResource;
use Filament\Resources\Pages\ListRecords;

class ListReview360Cycles extends ListRecords
{
    protected static string $resource = Review360CycleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Review360CycleResource::createAction(),
        ];
    }
}
